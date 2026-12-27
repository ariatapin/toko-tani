<?php

namespace App\Services\Procurement;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ProcurementStockReservationService
{
    /**
     * Harus dipanggil di dalam DB transaction aktif.
     *
     * @return array{reserved_lines:int,reserved_qty:int}
     */
    public function reserveForOrder(int $adminOrderId): array
    {
        if (! Schema::hasTable('admin_orders') || ! Schema::hasTable('admin_order_items') || ! Schema::hasTable('admin_products')) {
            return [
                'reserved_lines' => 0,
                'reserved_qty' => 0,
            ];
        }

        $selectColumns = ['id'];
        $hasReservedAt = Schema::hasColumn('admin_orders', 'stock_reserved_at');
        $hasReleasedAt = Schema::hasColumn('admin_orders', 'stock_released_at');
        if ($hasReservedAt) {
            $selectColumns[] = 'stock_reserved_at';
        }
        if ($hasReleasedAt) {
            $selectColumns[] = 'stock_released_at';
        }

        $order = DB::table('admin_orders')
            ->where('id', $adminOrderId)
            ->lockForUpdate()
            ->first($selectColumns);

        if (! $order) {
            throw ValidationException::withMessages([
                'order' => 'Order pengadaan tidak ditemukan untuk reserve stok.',
            ]);
        }

        if ($hasReservedAt && ! empty($order->stock_reserved_at) && ($hasReleasedAt === false || empty($order->stock_released_at))) {
            return [
                'reserved_lines' => 0,
                'reserved_qty' => 0,
            ];
        }

        $items = DB::table('admin_order_items')
            ->where('admin_order_id', $adminOrderId)
            ->lockForUpdate()
            ->get(['admin_product_id', 'product_name', 'qty']);

        $reservedLines = 0;
        $reservedQty = 0;

        foreach ($items as $item) {
            $product = DB::table('admin_products')
                ->where('id', (int) $item->admin_product_id)
                ->lockForUpdate()
                ->first(['id', 'name', 'stock_qty']);

            if (! $product) {
                throw ValidationException::withMessages([
                    'stock' => "Produk admin {$item->product_name} tidak ditemukan saat reserve stok.",
                ]);
            }

            $qty = max(0, (int) $item->qty);
            if ($qty <= 0) {
                continue;
            }

            if ((int) $product->stock_qty < $qty) {
                $name = trim((string) ($product->name ?? $item->product_name));
                throw ValidationException::withMessages([
                    'stock' => "Stock admin product {$name} tidak cukup untuk memproses order ini.",
                ]);
            }

            DB::table('admin_products')
                ->where('id', (int) $product->id)
                ->update([
                    'stock_qty' => ((int) $product->stock_qty) - $qty,
                    'updated_at' => now(),
                ]);

            $reservedLines++;
            $reservedQty += $qty;
        }

        $orderUpdate = ['updated_at' => now()];
        if ($hasReservedAt) {
            $orderUpdate['stock_reserved_at'] = now();
        }
        if ($hasReleasedAt) {
            $orderUpdate['stock_released_at'] = null;
        }

        DB::table('admin_orders')
            ->where('id', $adminOrderId)
            ->update($orderUpdate);

        return [
            'reserved_lines' => $reservedLines,
            'reserved_qty' => $reservedQty,
        ];
    }

    /**
     * Harus dipanggil di dalam DB transaction aktif.
     *
     * @return array{restored_lines:int,restored_qty:int}
     */
    public function releaseForOrder(int $adminOrderId): array
    {
        if (! Schema::hasTable('admin_orders') || ! Schema::hasTable('admin_order_items') || ! Schema::hasTable('admin_products')) {
            return [
                'restored_lines' => 0,
                'restored_qty' => 0,
            ];
        }

        $hasReservedAt = Schema::hasColumn('admin_orders', 'stock_reserved_at');
        $hasReleasedAt = Schema::hasColumn('admin_orders', 'stock_released_at');
        $selectColumns = ['id'];
        if ($hasReservedAt) {
            $selectColumns[] = 'stock_reserved_at';
        }
        if ($hasReleasedAt) {
            $selectColumns[] = 'stock_released_at';
        }

        $order = DB::table('admin_orders')
            ->where('id', $adminOrderId)
            ->lockForUpdate()
            ->first($selectColumns);

        if (! $order) {
            return [
                'restored_lines' => 0,
                'restored_qty' => 0,
            ];
        }

        if ($hasReservedAt && empty($order->stock_reserved_at)) {
            return [
                'restored_lines' => 0,
                'restored_qty' => 0,
            ];
        }

        if ($hasReleasedAt && ! empty($order->stock_released_at)) {
            return [
                'restored_lines' => 0,
                'restored_qty' => 0,
            ];
        }

        $items = DB::table('admin_order_items')
            ->where('admin_order_id', $adminOrderId)
            ->lockForUpdate()
            ->get(['admin_product_id', 'qty']);

        $restoredLines = 0;
        $restoredQty = 0;

        foreach ($items as $item) {
            $product = DB::table('admin_products')
                ->where('id', (int) $item->admin_product_id)
                ->lockForUpdate()
                ->first(['id', 'stock_qty']);

            if (! $product) {
                continue;
            }

            $qty = max(0, (int) $item->qty);
            if ($qty <= 0) {
                continue;
            }

            DB::table('admin_products')
                ->where('id', (int) $product->id)
                ->update([
                    'stock_qty' => ((int) $product->stock_qty) + $qty,
                    'updated_at' => now(),
                ]);

            $restoredLines++;
            $restoredQty += $qty;
        }

        $orderUpdate = ['updated_at' => now()];
        if ($hasReleasedAt) {
            $orderUpdate['stock_released_at'] = now();
        }

        DB::table('admin_orders')
            ->where('id', $adminOrderId)
            ->update($orderUpdate);

        return [
            'restored_lines' => $restoredLines,
            'restored_qty' => $restoredQty,
        ];
    }
}
