<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('aikaipin_manual_order_statistic_assignments') || $schema->hasColumn('aikaipin_manual_order_statistic_assignments', 'order_item_ids')) return;
        $schema->table('aikaipin_manual_order_statistic_assignments', function (Blueprint $table): void {
            $table->json('order_item_ids')->nullable()->after('matched_order_count');
        });
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if ($schema->hasTable('aikaipin_manual_order_statistic_assignments') && $schema->hasColumn('aikaipin_manual_order_statistic_assignments', 'order_item_ids')) {
            $schema->table('aikaipin_manual_order_statistic_assignments', fn (Blueprint $table) => $table->dropColumn('order_item_ids'));
        }
    }
};
