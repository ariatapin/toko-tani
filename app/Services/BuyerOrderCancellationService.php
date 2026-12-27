<?php

namespace App\Services;

use App\Models\User;
use App\Support\OrderStatusHistoryLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class BuyerOrderCancellationService
{
    public function __construct(
        protected PaymentMethodService $paymentMethods,
        protected OrderShipmentService $shipments,
        protected OrderStatusHistoryLogger $statusHistoryLogger
    ) {}

    /**
     * Batalkan order buyer yang masih aman dibatalkan tanpa mutasi ledger wallet.
     *
     * @return array{order_id:int,order_status:string,shipping_status:string}
     */
    public function cancelEligibleOrder(User $buyer, int $orderId): array
    {
        return DB::transaction(function () use ($buyer, $orderId): array {
            $order = DB::table('orders')
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first([
                    'id',
                    'buyer_id',
                    'seller_id',
                    'order_source',
                    'payment_method',
                    'payment_status',
                    'order_status',
                    'shipping_status',
                ]);

            if (! $order) {
                throw ValidationException::withMessages([
                    'order' => 'Order tidak ditemukan.',
                ]);
            }

            $orderStatus = strtolower(trim((string) ($order->order_status ?? '')));
            $paymentStatus = strtolower(trim((string) ($order->payment_status ?? '')));
            Gate::forUser($buyer)->authorize('order-belongs-to-buyer', $order);

            $paymentMethod = trim((string) ($order->payment_method ?? ''));
            $paymentKind = $paymentMethod !== '' && $this->paymentMethods->isSupported($paymentMethod)
                ? $this->paymentMethods->kind($paymentMethod)
                : null;
            if ($paymentKind !== 'bank') {
                throw ValidationException::withMessages([
                    'payment_method' => 'Pembatalan otomatis dari Pesanan Saya hanya tersedia untuk order transfer bank yang masih menunggu pembayaran/konfirmasi atau masih dikemas.',
                ]);
            }

            $fromStatus = null;
            $statusHistoryNote = null;

            if ($orderStatus === 'pending_payment' && in_array($paymentStatus, ['unpaid', 'pending_verification'], true)) {
                $fromStatus = 'pending_payment';
                $statusHistoryNote = $paymentStatus === 'pending_verification'
                    ? 'Buyer membatalkan order saat pembayaran masih menunggu konfirmasi.'
                    : 'Buyer membatalkan order sebelum pembayaran dikirim.';
            } elseif ($orderStatus === 'packed' && $paymentStatus === 'paid') {
                $fromStatus = 'packed';
                $statusHistoryNote = 'Buyer membatalkan order saat masih dikemas.';
            }

            if ($fromStatus === null || $statusHistoryNote === null) {
                throw ValidationException::withMessages([
                    'order_status' => 'Order hanya dapat dibatalkan saat masih menunggu pembayaran/konfirmasi atau masih dikemas.',
                ]);
            }

            if (Schema::hasTable('disputes')) {
                $hasDispute = DB::table('disputes')
                    ->where('order_id', $orderId)
                    ->lockForUpdate()
                    ->exists();

                if ($hasDispute) {
                    throw ValidationException::withMessages([
                        'dispute' => 'Order ini sudah memiliki sengketa. Selesaikan sengketa terlebih dahulu sebelum membatalkan order.',
                    ]);
                }
            }

            $this->restoreOrderStocks((string) ($order->order_source ?? ''), $orderId, $fromStatus);

            DB::table('orders')
                ->where('id', $orderId)
                ->update([
                    'order_status' => 'cancelled',
                    'shipping_status' => 'cancelled',
                    'updated_at' => now(),
                ]);

            $this->shipments->markCancelled($orderId);

            $this->statusHistoryLogger->log(
                orderId: $orderId,
                fromStatus: $fromStatus,
                toStatus: 'cancelled',
                actorUserId: (int) $buyer->id,
                actorRole: (string) $buyer->role,
                note: $statusHistoryNote
            );

            return [
                'order_id' => $orderId,
                'order_status' => 'cancelled',
                'shipping_status' => 'cancelled',
            ];
        });
    }

    private function restoreOrderStocks(string $orderSource, int $orderId, string $fromStatus): void
    {
        if (! Schema::hasTable('order_items')) {
            return;
        }

        $items = DB::table('order_items')
            ->where('order_id', $orderId)
            ->orderBy('id')
            ->get(['product_id', 'product_name', 'qty']);

        if ($items->isEmpty()) {
            return;
        }

        if ($orderSource === 'store_online') {
            $this->restoreStoreProductStocks($items, $orderId, $fromStatus);

            return;
        }

        if ($orderSource === 'farmer_p2p') {
            $this->restoreFarmerHarvestStocks($items);
        }
    }

    private function restoreStoreProductStocks(Collection $items, int $orderId, string $fromStatus): void
    {
        $qtyPerProduct = $items
            ->groupBy(fn ($item) => (int) ($item->product_id ?? 0))
            ->map(fn (Collection $group) => [
                'qty' => (int) $group->sum(fn ($item) => (int) ($item->qty ?? 0)),
                'name' => (string) ($group->first()->product_name ?? 'Produk'),
            ])
            ->filter(fn (array $meta, $productId) => (int) $productId > 0 && (int) ($meta['qty'] ?? 0) > 0);

        foreach ($qtyPerProduct as $productId => $meta) {
            $product = DB::table('store_products')
                ->where('id', (int) $productId)
                ->lockForUpdate()
                ->first(['id', 'mitra_id', 'name', 'stock_qty']);

            if (! $product) {
                throw ValidationException::withMessages([
                    'product' => "Produk store #{$productId} tidak ditemukan saat mengembalikan stok pembatalan order.",
                ]);
            }

            $qtyRestore = (int) ($meta['qty'] ?? 0);
            $stockBefore = (int) ($product->stock_qty ?? 0);
            $stockAfter = $stockBefore + $qtyRestore;

            DB::table('store_products')
                ->where('id', (int) $productId)
                ->update([
                    'stock_qty' => $stockAfter,
                    'updated_at' => now(),
                ]);

            $this->logStoreStockMutation(
                mitraId: (int) ($product->mitra_id ?? 0),
                productId: (int) $productId,
                productName: (string) ($product->name ?? ($meta['name'] ?? 'Produk')),
                qtyBefore: $stockBefore,
                qtyDelta: $qtyRestore,
                note: $fromStatus === 'pending_payment'
                    ? "Pengembalian stok karena order #{$orderId} dibatalkan buyer saat masih menunggu pembayaran/konfirmasi."
                    : "Pengembalian stok karena order #{$orderId} dibatalkan buyer saat masih dikemas."
            );
        }
    }

    private function restoreFarmerHarvestStocks(Collection $items): void
    {
        $qtyPerProduct = $items
            ->groupBy(fn ($item) => (int) ($item->product_id ?? 0))
            ->map(fn (Collection $group) => (int) $group->sum(fn ($item) => (int) ($item->qty ?? 0)))
            ->filter(fn ($qty, $productId) => (int) $productId > 0 && (int) $qty > 0);

        foreach ($qtyPerProduct as $productId => $qtyRestore) {
            $product = DB::table('farmer_harvests')
                ->where('id', (int) $productId)
                ->lockForUpdate()
                ->first(['id', 'stock_qty']);

            if (! $product) {
                throw ValidationException::withMessages([
                    'product' => "Produk panen #{$productId} tidak ditemukan saat mengembalikan stok pembatalan order.",
                ]);
            }

            DB::table('farmer_harvests')
                ->where('id', (int) $productId)
                ->update([
                    'stock_qty' => (int) ($product->stock_qty ?? 0) + (int) $qtyRestore,
                    'updated_at' => now(),
                ]);
        }
    }

    private function logStoreStockMutation(
        int $mitraId,
        int $productId,
        string $productName,
        int $qtyBefore,
        int $qtyDelta,
        ?string $note = null
    ): void {
        if (! Schema::hasTable('store_product_stock_mutations')) {
            return;
        }

        DB::table('store_product_stock_mutations')->insert([
            'mitra_id' => $mitraId,
            'store_product_id' => $productId,
            'product_name' => $productName,
            'change_type' => 'order_cancel',
            'qty_before' => $qtyBefore,
            'qty_delta' => $qtyDelta,
            'qty_after' => $qtyBefore + $qtyDelta,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
