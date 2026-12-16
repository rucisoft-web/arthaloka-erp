<?php

namespace Tests\Feature\Ledger;

use App\Models\CashBank\BankAccount;
use App\Models\CashBank\CashPayment;
use App\Models\Ledger\Account;
use App\Models\Ledger\FiscalPeriod;
use App\Models\Ledger\JournalEntry;
use App\Models\Ledger\JournalLine;
use App\Models\Ledger\JournalVoucher;
use App\Models\User;
use App\Services\Numbering\NumberingService;
use App\Services\Posting\PostingException;
use App\Services\Posting\PostingService;
use Tests\Feature\ArthalokaTestCase;

class PostingServiceTest extends ArthalokaTestCase
{
    private function voucher(array $lines, string $date = '2026-03-15'): JournalVoucher
    {
        $jv = JournalVoucher::create([
            'number' => app(NumberingService::class)->next('journal_voucher', new \DateTime($date)),
            'date' => $date,
            'notes' => 'Amortisasi sewa dibayar di muka',
        ]);
        foreach ($lines as $i => [$accountId, $debit, $credit]) {
            $jv->lines()->create(['company_id' => $jv->company_id, 'line_no' => $i + 1, 'account_id' => $accountId, 'debit' => $debit, 'credit' => $credit]);
        }

        return $jv->fresh();
    }

    public function test_balanced_voucher_posts_journal_with_number_and_audit(): void
    {
        $jv = $this->voucher([
            [$this->account('rent_expense'), '5000000', '0'],
            [$this->account('prepaid_rent'), '0', '5000000'],
        ]);

        $entry = app(PostingService::class)->post($jv);

        $this->assertSame('JE/2026/03/00001', $entry->number);
        $this->assertSame('5000000.0000', $entry->total_debit);
        $this->assertSame($entry->total_debit, $entry->total_credit);
        $this->assertSame('journal_voucher', $entry->source_type);
        $this->assertSame($entry->id, $jv->fresh()->journal_entry_id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'posted', 'auditable_type' => 'journal_voucher', 'auditable_id' => $jv->id]);
        $this->assertNotNull($entry->fiscal_period_id);
    }

    public function test_unbalanced_voucher_is_rejected_and_nothing_written(): void
    {
        $jv = $this->voucher([
            [$this->account('rent_expense'), '5000000', '0'],
            [$this->account('prepaid_rent'), '0', '4999999.99'],
        ]);

        $this->expectException(PostingException::class);
        try {
            app(PostingService::class)->post($jv);
        } finally {
            $this->assertSame(0, JournalEntry::count());
        }
    }

    public function test_header_account_cannot_be_posted(): void
    {
        $header = Account::where('code', '1101')->value('id');
        $jv = $this->voucher([[$header, '100', '0'], [$this->account('cash'), '0', '100']]);

        $this->expectExceptionMessage('Akun induk');
        app(PostingService::class)->post($jv);
    }

    public function test_lock_date_blocks_posting_for_users_without_bypass_right(): void
    {
        $this->company->update(['lock_date' => '2026-03-31']);
        $jv = $this->voucher([[$this->account('rent_expense'), '100', '0'], [$this->account('cash'), '0', '100']]);

        $accountant = User::create(['name' => 'Staf', 'email' => 'staf@test.local', 'password' => 'x']);
        $accountant->assignRole('Akuntan');
        $this->actingAs($accountant);

        $this->expectExceptionMessage('Tanggal Kunci');
        app(PostingService::class)->post($jv);
    }

    public function test_administrator_may_post_before_lock_date(): void
    {
        $this->company->update(['lock_date' => '2026-03-31']);
        $jv = $this->voucher([[$this->account('rent_expense'), '100', '0'], [$this->account('cash'), '0', '100']]);

        $this->assertNotNull(app(PostingService::class)->post($jv)->id);
    }

    public function test_closed_period_blocks_posting(): void
    {
        FiscalPeriod::where('period', 3)->update(['status' => 'closed']);
        $jv = $this->voucher([[$this->account('rent_expense'), '100', '0'], [$this->account('cash'), '0', '100']]);

        $this->expectExceptionMessage('sudah ditutup');
        app(PostingService::class)->post($jv);
    }

    public function test_repost_replaces_journal_and_keeps_number(): void
    {
        $jv = $this->voucher([[$this->account('rent_expense'), '100', '0'], [$this->account('cash'), '0', '100']]);
        $first = app(PostingService::class)->post($jv);

        $jv->lines()->update(['debit' => \DB::raw('debit * 2'), 'credit' => \DB::raw('credit * 2')]);
        $second = app(PostingService::class)->post($jv->fresh());

        $this->assertSame($first->number, $second->number);
        $this->assertSame(1, JournalEntry::count());
        $this->assertSame('200.0000', $second->total_debit);
        $this->assertDatabaseHas('audit_logs', ['event' => 'reposted', 'auditable_id' => $jv->id]);
    }

    public function test_void_creates_reversal_and_nets_to_zero(): void
    {
        $jv = $this->voucher([[$this->account('rent_expense'), '750000', '0'], [$this->account('cash'), '0', '750000']]);
        app(PostingService::class)->post($jv);

        $reversal = app(PostingService::class)->void($jv->fresh(), 'salah input');

        $this->assertTrue($reversal->is_reversal);
        $this->assertSame('void', $jv->fresh()->status->value);
        $net = JournalLine::where('account_id', $this->account('rent_expense'))->selectRaw('SUM(debit) - SUM(credit) AS n')->value('n');
        $this->assertSame(0, bccomp($net, '0', 4));
    }

    public function test_cash_payment_credits_bank_account_in_base_currency(): void
    {
        $bank = BankAccount::create(['account_id' => $this->account('bank_bca'), 'kind' => 'bank', 'bank_code' => 'BCA', 'account_number' => '1234567890']);
        $pay = CashPayment::create([
            'number' => 'BKK/TEST/1', 'date' => '2026-03-10', 'bank_account_id' => $bank->id, 'payee_name' => 'PLN',
        ]);
        $pay->lines()->create(['company_id' => $pay->company_id, 'account_id' => Account::where('code', '6104')->value('id'), 'amount' => '1250000', 'petty_voucher_number' => 'BON-001']);

        $entry = app(PostingService::class)->post($pay->fresh());

        $credit = $entry->lines()->where('account_id', $this->account('bank_bca'))->first();
        $this->assertSame('1250000.0000', $credit->credit);
        $this->assertSame('1234567890', $bank->fresh()->account_number, 'nomor rekening terenkripsi tetap terbaca');
        $this->assertNotSame('1234567890', \DB::table('bank_accounts')->value('account_number'), 'nomor rekening tidak tersimpan polos');
    }
}
