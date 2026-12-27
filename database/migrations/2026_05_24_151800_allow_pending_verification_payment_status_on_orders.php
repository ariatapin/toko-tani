<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        $this->replacePaymentStatusConstraint([
            'unpaid',
            'pending_verification',
            'paid',
            'refunded',
            'failed',
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        DB::table('orders')
            ->where('payment_status', 'pending_verification')
            ->update([
                'payment_status' => 'unpaid',
                'updated_at' => now(),
            ]);

        $this->replacePaymentStatusConstraint([
            'unpaid',
            'paid',
            'refunded',
            'failed',
        ]);
    }

    /**
     * @param  array<int, string>  $allowedStatuses
     */
    private function replacePaymentStatusConstraint(array $allowedStatuses): void
    {
        $driver = DB::connection()->getDriverName();
        $allowedSql = collect($allowedStatuses)
            ->map(fn (string $status): string => "'" . str_replace("'", "''", $status) . "'")
            ->implode(',');

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_payment_status');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_status CHECK (payment_status IN ({$allowedSql}))");

            return;
        }

        try {
            DB::statement('ALTER TABLE orders DROP CHECK chk_orders_payment_status');
        } catch (Throwable) {
            try {
                DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_orders_payment_status');
            } catch (Throwable) {
                // Constraint may not exist on older local databases.
            }
        }

        try {
            DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_status CHECK (payment_status IN ({$allowedSql}))");
        } catch (Throwable) {
            // Some SQLite/MySQL versions used in local tests do not support adding checks after table creation.
        }
    }
};
