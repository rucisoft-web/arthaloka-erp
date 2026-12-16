<?php

namespace App\Services\Inventory;

use App\Models\Core\Company;
use App\Models\Inventory\CostLayer;
use App\Models\Inventory\Item;
use App\Models\Inventory\ItemWarehouseBalance;
use App\Models\Inventory\StockMovement;
use App\Models\Inventory\Warehouse;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Kartu stok dan HPP (FR-IN-05, FR-IN-14, FR-IN-15; SRS 5.3 InventoryService).
 *
 * Gerakan masuk (qty > 0) membawa biaya tetap dari dokumennya. Gerakan keluar (qty < 0) dihitung
 * ulang dari urutan kartu stok: rata-rata tertimbang bergerak atau FIFO sesuai Data Usaha.
 * Setiap perubahan dokumen menghitung ulang kartu stok barang/gudang terkait mulai tanggal
 * paling awal yang terdampak, sehingga transaksi mundur tanggal (backdate) ikut membenahi HPP
 * dokumen sesudahnya. Dokumen lain yang HPP-nya berubah dikembalikan agar jurnalnya diposting ulang.
 */
class InventoryService
{
    /** @var array<int, bool> */
    private array $stockItems = [];

    /**
     * Ganti seluruh gerakan stok sebuah dokumen.
     *
     * @param  list<array{item_id:int, warehouse_id:int, qty:string, unit_cost?:string, source_line_id?:int|null, serial_or_batch?:string|null, expiry_date?:string|null}>  $lines
     *                                                                                                                                                                              qty bertanda dalam satuan dasar; unit_cost (IDR) wajib untuk gerakan masuk
     * @return list<array{0:string,1:int}> dokumen lain (morph alias, id) yang HPP-nya berubah
     */
    public function sync(Model $source, string $date, array $lines): array
    {
        return DB::transaction(function () use ($source, $date, $lines) {
            $old = StockMovement::where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->get();

            $pairs = [];
            foreach ($old as $m) {
                $this->touch($pairs, $m->item_id, $m->warehouse_id, $m->date->toDateString());
            }

            $stockLines = array_values(array_filter($lines, fn ($l) => $this->isStockItem($l['item_id']) && ! Money::isZero($l['qty'])));
            foreach ($stockLines as $l) {
                $this->touch($pairs, $l['item_id'], $l['warehouse_id'], $date);
            }

            $this->lockBalances($pairs);
            StockMovement::whereKey($old->modelKeys())->delete();

            foreach ($stockLines as $l) {
                $incoming = Money::cmp($l['qty'], '0') > 0;
                $unitCost = $incoming ? (string) ($l['unit_cost'] ?? '0') : '0';
                StockMovement::create([
                    'company_id' => $source->getAttribute('company_id'),
                    'item_id' => $l['item_id'],
                    'warehouse_id' => $l['warehouse_id'],
                    'date' => $date,
                    'source_type' => $source->getMorphClass(),
                    'source_id' => $source->getKey(),
                    'source_number' => $source->getAttribute('number'),
                    'source_line_id' => $l['source_line_id'] ?? null,
                    'qty' => $l['qty'],
                    'unit_cost' => $unitCost,
                    'total_cost' => $incoming ? Money::round(Money::mul($l['qty'], $unitCost, 6), 4) : '0',
                    'serial_or_batch' => $l['serial_or_batch'] ?? null,
                    'expiry_date' => $l['expiry_date'] ?? null,
                ]);
            }

            $affected = [];
            foreach ($pairs as [$itemId, $warehouseId, $from]) {
                foreach ($this->recalculate($itemId, $warehouseId, $from) as $key => $doc) {
                    $affected[$key] = $doc;
                }
            }
            unset($affected[$source->getMorphClass().':'.$source->getKey()]);

            return array_values($affected);
        });
    }

    /** @return list<array{0:string,1:int}> */
    public function remove(Model $source): array
    {
        return $this->sync($source, now()->toDateString(), []);
    }

    /**
     * Total HPP (IDR, positif) per baris sumber dari gerakan keluar sebuah dokumen.
     *
     * @return array<int, string>
     */
    public function issuedCostByLine(Model $source): array
    {
        return StockMovement::where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->where('qty', '<', 0)
            ->get()
            ->groupBy('source_line_id')
            ->map(fn ($rows) => Money::neg(Money::sum($rows->pluck('total_cost'))))
            ->all();
    }

    /**
     * Hitung ulang kartu stok satu barang di satu gudang mulai tanggal tertentu.
     *
     * @return array<string, array{0:string,1:int}> dokumen yang HPP gerakan keluarnya berubah
     */
    public function recalculate(int $itemId, int $warehouseId, string $fromDate): array
    {
        $company = Company::findOrFail(Warehouse::whereKey($warehouseId)->value('company_id'));
        $fifo = $company->inventory_cost_method === 'fifo';
        $allowNegative = (bool) $company->allow_negative_stock;

        $base = StockMovement::where('item_id', $itemId)->where('warehouse_id', $warehouseId);

        if ($fifo) {
            CostLayer::where('item_id', $itemId)->where('warehouse_id', $warehouseId)->delete();
            $movements = (clone $base)->orderBy('date')->orderBy('id')->get();
            $runningQty = '0';
            $runningValue = '0';
        } else {
            $prev = (clone $base)->where('date', '<', $fromDate)->orderByDesc('date')->orderByDesc('id')->first();
            $movements = (clone $base)->where('date', '>=', $fromDate)->orderBy('date')->orderBy('id')->get();
            $runningQty = $prev ? (string) $prev->running_qty : '0';
            $runningValue = $prev ? (string) $prev->running_value : '0';
        }

        $lastUnitCost = $this->lastKnownCost($itemId, $warehouseId);
        $layers = [];
        $changed = [];

        foreach ($movements as $m) {
            $qty = (string) $m->qty;
            if (Money::cmp($qty, '0') > 0) {
                $total = (string) $m->total_cost;
                $unit = (string) $m->unit_cost;
                if ($fifo) {
                    $layers[] = ['movement' => $m, 'remaining' => $qty, 'unit' => $unit];
                }
                $lastUnitCost = $unit;
            } else {
                $out = Money::neg($qty);
                if (! $allowNegative && Money::cmp($runningQty, $out) < 0) {
                    $code = Item::whereKey($itemId)->value('code');
                    throw new InsufficientStockException("Stok {$code} tidak cukup pada {$m->date->format('d/m/Y')} ({$m->source_number}): tersedia {$this->fmt($runningQty)}, dibutuhkan {$this->fmt($out)}.");
                }
                $cost = $fifo
                    ? $this->consumeLayers($layers, $out, $lastUnitCost)
                    : $this->averageCost($runningQty, $runningValue, $out, $lastUnitCost);
                $total = Money::neg($cost);
                $unit = Money::div($cost, $out, 4);

                if (Money::cmp($total, (string) $m->total_cost) !== 0) {
                    $changed[$m->source_type.':'.$m->source_id] = [$m->source_type, $m->source_id];
                }
            }

            $runningQty = Money::add($runningQty, $qty);
            $runningValue = Money::add($runningValue, $total);
            $m->forceFill([
                'unit_cost' => $unit,
                'total_cost' => $total,
                'running_qty' => $runningQty,
                'running_value' => $runningValue,
                'cost_is_final' => true,
            ])->saveQuietly();
        }

        if ($fifo) {
            foreach ($layers as $layer) {
                if (Money::cmp($layer['remaining'], '0') > 0) {
                    CostLayer::create([
                        'company_id' => $company->id,
                        'item_id' => $itemId,
                        'warehouse_id' => $warehouseId,
                        'date' => $layer['movement']->date,
                        'stock_movement_id' => $layer['movement']->id,
                        'qty_in' => $layer['movement']->qty,
                        'qty_remaining' => $layer['remaining'],
                        'unit_cost' => $layer['unit'],
                    ]);
                }
            }
        }

        $last = (clone $base)->orderByDesc('date')->orderByDesc('id')->first();
        $qtyOnHand = $last ? (string) $last->running_qty : '0';
        $value = $last ? (string) $last->running_value : '0';
        ItemWarehouseBalance::updateOrCreate(
            ['item_id' => $itemId, 'warehouse_id' => $warehouseId],
            [
                'company_id' => $company->id,
                'qty_on_hand' => $qtyOnHand,
                'value' => $value,
                'avg_cost' => Money::cmp($qtyOnHand, '0') > 0 ? Money::div($value, $qtyOnHand, 4) : $lastUnitCost,
            ],
        );

        return $changed;
    }

    /** Rata-rata bergerak; bila stok habis, sisa nilai ikut keluar agar tidak ada residu pembulatan. */
    private function averageCost(string $runningQty, string $runningValue, string $out, string $fallbackUnit): string
    {
        if (Money::cmp($runningQty, '0') <= 0) {
            return Money::round(Money::mul($out, $fallbackUnit, 6), 4);
        }
        if (Money::cmp($runningQty, $out) === 0) {
            return Money::round($runningValue, 4);
        }

        return Money::round(Money::mul($out, Money::div($runningValue, $runningQty, 8), 8), 4);
    }

    /**
     * @param  array<int, array{movement:StockMovement, remaining:string, unit:string}>  $layers
     */
    private function consumeLayers(array &$layers, string $out, string $fallbackUnit): string
    {
        $cost = '0';
        foreach ($layers as &$layer) {
            if (Money::isZero($out)) {
                break;
            }
            if (Money::cmp($layer['remaining'], '0') <= 0) {
                continue;
            }
            $take = Money::cmp($layer['remaining'], $out) < 0 ? $layer['remaining'] : $out;
            $cost = Money::add($cost, Money::mul($take, $layer['unit'], 6));
            $layer['remaining'] = Money::sub($layer['remaining'], $take);
            $out = Money::sub($out, $take);
        }
        unset($layer);
        if (! Money::isZero($out)) {
            $cost = Money::add($cost, Money::mul($out, $fallbackUnit, 6));
        }

        return Money::round($cost, 4);
    }

    private function lastKnownCost(int $itemId, int $warehouseId): string
    {
        return (string) (ItemWarehouseBalance::where('item_id', $itemId)->where('warehouse_id', $warehouseId)->value('avg_cost')
            ?? Item::whereKey($itemId)->value('purchase_price')
            ?? '0');
    }

    /** @param array<string, array{0:int,1:int,2:string}> $pairs */
    private function touch(array &$pairs, int $itemId, int $warehouseId, string $date): void
    {
        $key = $itemId.':'.$warehouseId;
        if (! isset($pairs[$key]) || $date < $pairs[$key][2]) {
            $pairs[$key] = [$itemId, $warehouseId, $date];
        }
    }

    /**
     * Kunci baris saldo (NFR-04) agar posting paralel untuk barang/gudang yang sama berurutan.
     *
     * @param  array<string, array{0:int,1:int,2:string}>  $pairs
     */
    private function lockBalances(array $pairs): void
    {
        ksort($pairs);
        foreach ($pairs as [$itemId, $warehouseId]) {
            $exists = ItemWarehouseBalance::where('item_id', $itemId)->where('warehouse_id', $warehouseId)->lockForUpdate()->exists();
            if (! $exists) {
                ItemWarehouseBalance::query()->insertOrIgnore([
                    'company_id' => Warehouse::whereKey($warehouseId)->value('company_id'),
                    'item_id' => $itemId,
                    'warehouse_id' => $warehouseId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                ItemWarehouseBalance::where('item_id', $itemId)->where('warehouse_id', $warehouseId)->lockForUpdate()->first();
            }
        }
    }

    private function isStockItem(int $itemId): bool
    {
        return $this->stockItems[$itemId] ??= Item::whereKey($itemId)->value('type') === 'inventory';
    }

    private function fmt(string $qty): string
    {
        return rtrim(rtrim(number_format((float) $qty, 6, ',', '.'), '0'), ',');
    }
}
