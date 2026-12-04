<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        if (!Schema::connection($connection)->hasTable('assistant_operation_misc_fees')) return;

        DB::connection($connection)->table('assistant_operation_misc_fees')->update([
            'exchange_rate' => 6.5,
            'amount_usd' => DB::raw('ROUND(amount_rmb / 6.5, 2)'),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        if (!Schema::connection($connection)->hasTable('assistant_operation_misc_fees')) return;

        DB::connection($connection)->table('assistant_operation_misc_fees')->update([
            'exchange_rate' => 7.0,
            'amount_usd' => DB::raw('ROUND(amount_rmb / 7.0, 2)'),
            'updated_at' => now(),
        ]);
    }
};
