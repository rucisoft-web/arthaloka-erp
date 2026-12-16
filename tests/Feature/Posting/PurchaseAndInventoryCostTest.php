<?php

namespace Tests\Feature\Posting;

use App\Enums\DocumentStatus;
use App\Models\Inventory\Item;
use App\Models\Inventory\ItemWarehouseBalance;
use App\Models\Purchase\GoodsReceipt;
use App\Models\Purchase\PurchaseDownPayment;
use App\Models\Purchase\PurchaseInvoice;
use App\Models\Purchase\PurchasePayment;
use App\Models\Sales\SalesDelivery;
use App\Models\System\DocumentCharge;
use App\Models\Tax\TaxCode;
use App\Models\Tax\TaxInvoice;
use App\Models\Tax\WithholdingSlip;
use Tests\Feature\ArthalokaTestCase;

class PurchaseAndInventoryCostTest extends ArthalokaTestCase
{
    use BuildsTradingData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTradingData();
    }

    /** @param list<array<string, mixed>> $lines */
    private function purchaseInvoice(array $attrs, array $lines): PurchaseInvoice
    {
        $invoice = PurchaseInvoice::create($attrs + [
            'number' => $this->no('PI'), 'vendor_id' => $this->vendor->id, 'due_date' => $attrs['date'],
            'tax_transaction_code' => '01', 'tax_invoice_number' => '04002600000001',
        ]);
        foreach ($lines as $i => $l) {
            $invoice->lines()->create($this->line($l + ['line_no' => $i + 1]));
        }

        return $invoice;
    }

    private function delivery(string $date, string $qty): SalesDelivery
    {
        $delivery = SalesDelivery::create(['number' => $this->no('DO'), 'date' => $date, 'customer_id' => $this->customer->id]);
        $delivery->lines()->create($this->line(['qty' => $qty]));
        $this->workflow()->post($delivery);

        return $delivery;
    }

    private function goodsReceipt(string $date, string $qty, string $unitPrice): GoodsReceipt
    {
        $receipt = GoodsReceipt::create(['number' => $this->no('GR'), 'date' => $date, 'vendor_id' => $this->vendor->id]);
        $receipt->lines()->create($this->line(['qty' => $qty, 'unit_price' => $unitPrice]));
        $this->workflow()->post($receipt);

        return $receipt;
    }

    public function test_invoice_for_received_goods_moves_landed_cost_into_inventory_and_records_input_vat(): void
    {
        $receipt = $this->goodsReceipt('2026-09-01', '10', '500000');
        $this->assertMoney('5000000', $this->journalNet($receipt->journalEntry)['inventory']);

        $invoice = $this->purchaseInvoice(['date' => '2026-09-05'], [
            ['qty' => 10, 'unit_price' => '500000', 'tax_code_id' => $this->ppn, 'goods_receipt_line_id' => $receipt->lines()->value('id')],
        ]);
        DocumentCharge::create([
            'company_id' => $this->company->id, 'chargeable_type' => 'purchase_invoice', 'chargeable_id' => $invoice->id,
            'account_id' => $this->account('inventory'), 'amount' => '300000', 'allocate_to_cost' => true, 'allocation_method' => 'value',
        ]);
        $net = $this->journalNet($this->workflow()->post($invoice));

        $this->assertMoney('5300000', $net['unbilled_purchase'], 'harga faktur + ongkos kirim dialokasikan');
        $this->assertMoney('550000', $net['vat_in'], 'PPN 12% x DPP nilai lain 11/12');
        $this->assertMoney('-5850000', $net['accounts_payable']);

        $receiptNet = $this->journalNet($receipt->fresh()->journalEntry);
        $this->assertMoney('5300000', $receiptNet['inventory'], 'penerimaan diposting ulang ke harga faktur');
        $this->assertMoney('-5300000', $receiptNet['unbilled_purchase']);
        $this->assertMoney('5300000', ItemWarehouseBalance::value('value'));

        $tax = TaxInvoice::where('direction', 'input')->sole();
        $this->assertMoney('550000', $tax->ppn_amount);
        $this->assertTrue((bool) $tax->is_creditable);
        $this->assertSame(DocumentStatus::Completed, $receipt->fresh()->status);
    }

    public function test_service_invoice_paid_with_pph23_withheld_creates_withholding_slip(): void
    {
        $service = Item::create([
            'code' => 'JS-001', 'name' => 'Jasa Servis AC', 'type' => 'service',
            'base_unit_id' => $this->item->base_unit_id, 'expense_account_id' => $this->account('rent_expense'),
        ]);
        $invoice = $this->purchaseInvoice(['date' => '2026-10-01', 'invoice_kind' => 'expense'], [
            ['item_id' => $service->id, 'warehouse_id' => null, 'qty' => 1, 'unit_price' => '1000000'],
        ]);
        $this->workflow()->post($invoice);

        $payment = PurchasePayment::create(['number' => $this->no('PP'), 'date' => '2026-10-10', 'vendor_id' => $this->vendor->id, 'bank_account_id' => $this->bank->id]);
        $payment->allocations()->create([
            'company_id' => $this->company->id, 'purchase_invoice_id' => $invoice->id, 'amount' => '980000',
            'pph_tax_code_id' => TaxCode::where('code', 'PPH23-JASA')->value('id'), 'pph_amount' => '20000',
        ]);
        $net = $this->journalNet($this->workflow()->post($payment));

        $this->assertMoney('1000000', $net['accounts_payable']);
        $this->assertMoney('-20000', $net['pph23_payable']);
        $this->assertMoney('-980000', $net['bank_bca']);
        $this->assertSame(DocumentStatus::Completed, $invoice->fresh()->status);

        $slip = WithholdingSlip::where('direction', 'withheld_by_us')->sole();
        $this->assertMoney('1000000', $slip->base_amount);
        $this->assertMoney('20000', $slip->tax_amount);
    }

    public function test_purchase_down_payment_is_deducted_from_invoice_payable(): void
    {
        $dp = PurchaseDownPayment::create([
            'number' => $this->no('PDP'), 'date' => '2026-11-01', 'vendor_id' => $this->vendor->id,
            'tax_code_id' => $this->ppn, 'dpp_amount' => '1000000',
        ]);
        $dpNet = $this->journalNet($this->workflow()->post($dp));
        $this->assertMoney('1000000', $dpNet['purchase_down_payment']);
        $this->assertMoney('-1110000', $dpNet['accounts_payable']);

        $invoice = $this->purchaseInvoice(['date' => '2026-11-05'], [
            ['qty' => 10, 'unit_price' => '500000', 'tax_code_id' => $this->ppn],
        ]);
        $invoice->downPayments()->create(['company_id' => $this->company->id, 'purchase_down_payment_id' => $dp->id, 'amount' => '1000000', 'tax_amount' => '110000']);
        $net = $this->journalNet($this->workflow()->post($invoice));

        $this->assertMoney('5000000', $net['inventory'], 'barang tanpa penerimaan langsung masuk persediaan');
        $this->assertMoney('440000', $net['vat_in'], '550.000 - 110.000 yang sudah dikreditkan saat uang muka');
        $this->assertMoney('-1000000', $net['purchase_down_payment']);
        $this->assertMoney('-4440000', $net['accounts_payable']);
        $this->assertMoney('1110000', $dp->fresh()->used_amount);
    }

    /** SRS 6.5: transaksi mundur tanggal menghitung ulang HPP dokumen sesudahnya dan memposting ulang jurnalnya. */
    public function test_backdated_receipt_recalculates_average_cost_of_later_delivery(): void
    {
        $this->stockIn('2026-09-01', '10', '100');
        $delivery = $this->delivery('2026-09-10', '4');
        $journalNumber = $delivery->journalEntry->number;
        $this->assertMoney('400', $this->journalNet($delivery->journalEntry)['delivered_not_invoiced']);

        $this->goodsReceipt('2026-09-05', '10', '150');

        $delivery->refresh();
        $this->assertMoney('500', $delivery->lines()->value('cost_amount'), 'rata-rata (1.000 + 1.500) / 20 x 4');
        $this->assertMoney('500', $this->journalNet($delivery->journalEntry)['delivered_not_invoiced']);
        $this->assertSame($journalNumber, $delivery->journalEntry->number, 'nomor jurnal tetap');
        $this->assertMoney('2000', ItemWarehouseBalance::value('value'));
    }

    public function test_fifo_issues_oldest_layers_first(): void
    {
        $this->company->update(['inventory_cost_method' => 'fifo']);
        $this->stockIn('2026-09-01', '10', '100');
        $this->stockIn('2026-09-02', '10', '130');

        $delivery = $this->delivery('2026-09-03', '15');

        $this->assertMoney('1650', $delivery->lines()->value('cost_amount'), '10 x 100 + 5 x 130');
        $this->assertMoney('650', ItemWarehouseBalance::value('value'));
    }
}
