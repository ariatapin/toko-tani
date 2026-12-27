<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('admin_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('admin_orders', 'stock_reserved_at')) {
                $table->timestamp('stock_reserved_at')->nullable()->after('notes');
            }

            if (! Schema::hasColumn('admin_orders', 'stock_released_at')) {
                $table->timestamp('stock_released_at')->nullable()->after('stock_reserved_at');
            }
        });

        DB::table('admin_orders')
            ->whereNull('stock_reserved_at')
            ->whereIn('status', ['pending', 'approved', 'processing', 'shipped'])
            ->update([
                'stock_reserved_at' => DB::raw('created_at'),
            ]);
    }

    public function down(): void
    {
        Schema::table('admin_orders', function (Blueprint $table) {
            if (Schema::hasColumn('admin_orders', 'stock_released_at')) {
                $table->dropColumn('stock_released_at');
            }

            if (Schema::hasColumn('admin_orders', 'stock_reserved_at')) {
                $table->dropColumn('stock_reserved_at');
            }
        });
    }
};
