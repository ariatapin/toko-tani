<?php

namespace App\Services;

class WalletService
{
    public function __construct(
        private readonly WalletLedgerService $ledger
    ) {
    }

    public function getBalance(int $userId): float
    {
        return $this->ledger->balance($userId);
    }

    public function getReservedWithdrawAmount(int $userId): float
    {
        return $this->ledger->reservedWithdrawAmount($userId);
    }

    public function getAvailableBalance(int $userId): float
    {
        return $this->ledger->availableBalance($userId);
    }
}
