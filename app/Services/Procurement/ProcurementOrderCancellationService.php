<?php

namespace App\Services\Procurement;

use Illuminate\Validation\ValidationException;

class ProcurementOrderCancellationService
{
    public function __construct(
        private readonly ProcurementStockReservationService $stockReservationService
    ) {
    }

    public function assertCancellablePaymentState(object $order, bool $hasPaymentColumns): void
    {
        if (! $hasPaymentColumns) {
            return;
        }

        $paymentStatus = strtolower(trim((string) ($order->payment_status ?? 'unpaid')));
        if ($paymentStatus === 'paid') {
            throw ValidationException::withMessages([
                'status' => 'Order dengan pembayaran paid tidak dapat dibatalkan langsung. Gunakan alur refund terlebih dahulu.',
            ]);
        }

        if ($paymentStatus === 'pending_verification') {
            throw ValidationException::withMessages([
                'status' => 'Order dengan pembayaran pending_verification tidak dapat dibatalkan. Selesaikan verifikasi pembayaran terlebih dahulu.',
            ]);
        }
    }

    /**
     * Harus dipanggil di dalam DB transaction aktif.
     *
     * @return array{restored_lines:int,restored_qty:int}
     */
    public function restoreReservedStock(int $adminOrderId): array
    {
        return $this->stockReservationService->releaseForOrder($adminOrderId);
    }
}
