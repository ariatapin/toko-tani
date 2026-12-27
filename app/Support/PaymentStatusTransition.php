<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class PaymentStatusTransition
{
    private const ALLOWED = [
        'unpaid' => ['pending_verification'],
        'pending_verification' => ['paid', 'failed'],
        'paid' => [],
        'failed' => ['pending_verification'],
        'refunded' => [],
    ];

    private const TARGET_MESSAGES = [
        'pending_verification' => 'Pembayaran harus unpaid sebelum pending_verification.',
        'paid' => 'Pembayaran harus pending_verification atau failed sebelum paid.',
        'failed' => 'Pembayaran harus pending_verification sebelum failed.',
        'refunded' => 'Status pembayaran tidak dapat di-refund dari state saat ini.',
    ];

    public function canTransition(string $from, string $to): bool
    {
        $allowedTargets = self::ALLOWED[$from] ?? [];

        return in_array($to, $allowedTargets, true);
    }

    public function allowedTargets(string $from): array
    {
        return self::ALLOWED[$from] ?? [];
    }

    public function assertTransition(string $from, string $to): void
    {
        if ($this->canTransition($from, $to)) {
            return;
        }

        throw ValidationException::withMessages([
            'payment_status' => self::TARGET_MESSAGES[$to] ?? 'Transisi status pembayaran tidak valid.',
        ]);
    }
}
