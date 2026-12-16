<?php

namespace Tests\Feature\Posting;

use App\Enums\DocumentStatus;
use App\Models\Inventory\ItemWarehouseBalance;
use App\Models\Sales\SalesDelivery;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReceipt;
use App\Models\System\DocumentCharge;
use App\Models\Tax\TaxCode;
use App\Models\Tax\TaxInvoice;
use App\Models\Tax\WithholdingSlip;
use App\Services\Posting\PostingException;
use Tests\Feature\ArthalokaTestCase;

class SalesPostingTest extends ArthalokaTestCase
{
    use BuildsTradingData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTradingData();
    }

    private function invoice(array $attrs, array $lines): SalesInvoice
    {
        $invoice = SalesInvoice::create($attrs + ['number' => $this->no('SI'), 'customer_id' => $this->customer->id, 'due_date' => $attrs['date']]);
        foreach ($lines as $i => $l) {
            $invoice->lines()->create($this->line($l + ['line_no' => $i + 1]));
        }

        return $invoice;
    }

    /** SRS 6.5: Rp 11.100.000 termasuk PPN 11% untuk 10 unit HPP rata-rata Rp 600.000. */
    public function test_srs_acceptance_example_invoice_with_tax_inclusive_price(): void
    {
        $this->stockIn('2026-04-01', '10', '600000');

        $invoice = $this->invoice(['date' => '2026-04-10', 'tax_inclusive' => true, 'tax_transaction_code' => '04'], [
            ['qty' => 10, 'unit_price' => '1110000', 'tax_code_id' => $this->ppn],
        ]);
        $entry = $this->workflow()->post($invoice);
        $net = $this->journalNet($entry);

        $this->assertMoney('11100000', $net['accounts_receivable']);
        $this->assertMoney('-10000000', $net['sales']);
        $this->assertMoney('-1100000', $net['vat_out']);
        $this->assertMoney('6000000', $net['cogs']);
        $this->assertMoney('-6000000', $net['inventory']);
        $this->assertSame($entry->total_debit, $entry->total_credit);
        $this->assertMoney('0', ItemWarehouseBalance::value('qty_on_hand'));

        $tax = TaxInvoice::where('direction', 'output')->sole();
        $this->assertMoney('10000000', $tax->dpp_amount);
        $this->assertMoney('9166666.67', $tax->dpp_other_amount, 'DPP nilai lain 11/12');
        $this->assertMoney('1100000', $tax->ppn_amount);
        $this->assertSame('0012345678901000', $tax->counterparty_tax_id);
        $this->assertSame([2026, 4], [$tax->period_year, $tax->period_month]);
    }

    public function test_order_delivery_invoice_receipt_flow_updates_statuses_and_uses_delivered_goods_account(): void
    {
        $this->stockIn('2026-05-01', '20', '10000');

        $order = SalesOrder::create(['number' => $this->no('SO'), 'date' => '2026-05-02', 'customer_id' => $this->customer->id]);
        $orderLine = $order->lines()->create($this->line(['qty' => 10, 'qty_base' => 10, 'unit_price' => '15000', 'tax_code_id' => $this->ppn]));

        $delivery = SalesDelivery::create(['number' => $this->no('DO'), 'date' => '2026-05-03', 'customer_id' => $this->customer->id]);
        $deliveryLine = $delivery->lines()->create($this->line(['qty' => 10, 'sales_order_line_id' => $orderLine->id]));
        $deliveryEntry = $this->workflow()->post($delivery);

        $this->assertMoney('100000', $this->journalNet($deliveryEntry)['delivered_not_invoiced']);
        $this->assertSame(DocumentStatus::Completed, $order->fresh()->status);

        $invoice = $this->invoice(['date' => '2026-05-04', 'tax_transaction_code' => '04'], [
            ['qty' => 10, 'unit_price' => '15000', 'tax_code_id' => $this->ppn, 'sales_order_line_id' => $orderLine->id, 'sales_delivery_line_id' => $deliveryLine->id],
        ]);
        $net = $this->journalNet($this->workflow()->post($invoice));

        $this->assertMoney('166500', $net['accounts_receivable'], '150.000 + PPN 11%');
        $this->assertMoney('100000', $net['cogs']);
        $this->assertMoney('-100000', $net['delivered_not_invoiced']);
        $this->assertArrayNotHasKey('inventory', $net, 'stok sudah berkurang saat pengiriman');
        $this->assertSame(DocumentStatus::Completed, $delivery->fresh()->status);

        $receipt = SalesReceipt::create(['number' => $this->no('SR'), 'date' => '2026-05-20', 'customer_id' => $this->customer->id, 'bank_account_id' => $this->bank->id]);
        $receipt->allocations()->create(['company_id' => $this->company->id, 'sales_invoice_id' => $invoice->id, 'amount' => '100000']);
        $this->workflow()->post($receipt);
        $this->assertSame(DocumentStatus::Partial, $invoice->fresh()->status);
        $this->assertMoney('66500', $invoice->fresh()->balance_due);

        $pph23 = TaxCode::where('code', 'PPH23-JASA')->value('id');
        $receipt2 = SalesReceipt::create(['number' => $this->no('SR'), 'date' => '2026-05-21', 'customer_id' => $this->customer->id, 'bank_account_id' => $this->bank->id, 'bank_charge_amount' => '6500']);
        $receipt2->allocations()->create(['company_id' => $this->company->id, 'sales_invoice_id' => $invoice->id, 'amount' => '63500', 'pph_tax_code_id' => $pph23, 'pph_amount' => '3000', 'withholding_slip_number' => 'BP-77']);
        $net2 = $this->journalNet($this->workflow()->post($receipt2));

        $this->assertMoney('57000', $net2['bank_bca']);
        $this->assertMoney('6500', $net2['bank_charge']);
        $this->assertMoney('3000', $net2['prepaid_pph23']);
        $this->assertMoney('-66500', $net2['accounts_receivable']);
        $this->assertSame(DocumentStatus::Completed, $invoice->fresh()->status);
        $this->assertSame('BP-77', WithholdingSlip::where('direction', 'withheld_from_us')->sole()->number);
    }

    public function test_tiered_line_discount_and_header_discount_are_journaled_separately(): void
    {
        $this->stockIn('2026-06-01', '5', '1000');
        $invoice = $this->invoice(['date' => '2026-06-02', 'discount_percent' => '10'], [
            ['qty' => 2, 'unit_price' => '50000', 'discount_percent' => '10+5', 'tax_code_id' => $this->ppn],
        ]);
        DocumentCharge::create(['company_id' => $this->company->id, 'chargeable_type' => 'sales_invoice', 'chargeable_id' => $invoice->id, 'account_id' => $this->account('freight_revenue'), 'amount' => '20000']);

        $net = $this->journalNet($this->workflow()->post($invoice));
        $invoice->refresh();

        $this->assertMoney('85500', $invoice->subtotal, '100.000 - 10% - 5%');
        $this->assertMoney('8550', $invoice->discount_amount);
        $this->assertMoney('76950', $invoice->dpp_amount);
        $this->assertMoney('8464.50', $invoice->tax_amount);
        $this->assertMoney('105414.50', $invoice->total);
        $this->assertMoney('-100000', $net['sales']);
        $this->assertMoney('23050', $net['sales_discount']);
        $this->assertMoney('-20000', $net['freight_revenue']);
        $this->assertMoney('105414.50', $net['accounts_receivable']);
    }

    public function test_negative_stock_is_rejected_by_default(): void
    {
        $this->stockIn('2026-07-01', '3', '1000');
        $invoice = $this->invoice(['date' => '2026-07-02'], [['qty' => 5, 'unit_price' => '2000']]);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('Stok BK-001 tidak cukup');
        $this->workflow()->post($invoice);
    }

    public function test_voiding_follows_document_chain_and_restores_stock(): void
    {
        $this->stockIn('2026-08-01', '10', '1000');
        $delivery = SalesDelivery::create(['number' => $this->no('DO'), 'date' => '2026-08-02', 'customer_id' => $this->customer->id]);
        $deliveryLine = $delivery->lines()->create($this->line(['qty' => 4]));
        $this->workflow()->post($delivery);
        $invoice = $this->invoice(['date' => '2026-08-03'], [['qty' => 4, 'unit_price' => '2000', 'sales_delivery_line_id' => $deliveryLine->id]]);
        $this->workflow()->post($invoice);

        try {
            $this->workflow()->void($delivery->fresh(), 'salah kirim');
            $this->fail('Pengiriman yang sudah difakturkan tidak boleh dibatalkan');
        } catch (PostingException $e) {
            $this->assertStringContainsString('dokumen turunannya', $e->getMessage());
        }

        $this->workflow()->void($invoice->fresh(), 'salah kirim');
        $this->workflow()->void($delivery->fresh(), 'salah kirim');

        $this->assertMoney('10', ItemWarehouseBalance::value('qty_on_hand'));
        $this->assertSame(DocumentStatus::Void, $delivery->fresh()->status);
    }
}
