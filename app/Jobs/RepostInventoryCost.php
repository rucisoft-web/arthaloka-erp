<?php

namespace App\Jobs;

use App\Models\Sales\SalesDelivery;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesInvoiceLine;
use App\Services\Documents\DocumentPostingWorkflow;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Posting ulang jurnal dokumen yang HPP-nya berubah setelah kartu stok dihitung ulang
 * (transaksi mundur tanggal, SRS 5.3 RecalculateCost; kriteria penerimaan 6.5).
 */
class RepostInventoryCost implements ShouldQueue
{
    use Queueable;

    /** @param list<array{0:string,1:int}> $documents */
    public function __construct(public array $documents) {}

    public function handle(DocumentPostingWorkflow $workflow, CurrentCompany $company): void
    {
        $seen = [];
        $queue = $this->documents;
        while ($queue) {
            [$type, $id] = array_shift($queue);
            if (isset($seen["$type:$id"])) {
                continue;
            }
            $seen["$type:$id"] = true;

            $class = Relation::getMorphedModel($type) ?? $type;
            $document = $class::withoutGlobalScopes()->find($id);
            if (! $document) {
                continue;
            }

            $company->runAs($document->company_id, function () use ($workflow, $document, &$queue) {
                $workflow->repostCost($document);

                if ($document instanceof SalesDelivery) {
                    $invoiceIds = SalesInvoiceLine::whereIn('sales_delivery_line_id', $document->lines()->select('id'))
                        ->distinct()->pluck('sales_invoice_id');
                    foreach ($invoiceIds as $invoiceId) {
                        $queue[] = [(new SalesInvoice)->getMorphClass(), $invoiceId];
                    }
                }
            });
        }
    }
}
