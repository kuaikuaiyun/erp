<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if (! $schema->hasTable('danbao_general_placement_link_submissions')) return;
        $schema->table('danbao_general_placement_link_submissions', function (Blueprint $table) use ($schema): void {
            if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'product_name')) $table->string('product_name', 191)->nullable()->after('report_no');
            if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'own_placement_link')) $table->string('own_placement_link', 2048)->nullable()->after('product_name');
            if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'competitor_link')) $table->string('competitor_link', 2048)->nullable()->after('own_placement_link');
            if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'reject_reason')) $table->string('reject_reason', 32)->nullable()->after('review_remark');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if (! $schema->hasTable('danbao_general_placement_link_submissions')) return;
        $columns = array_filter(['product_name', 'own_placement_link', 'competitor_link', 'reject_reason'], fn (string $column): bool => $schema->hasColumn('danbao_general_placement_link_submissions', $column));
        if ($columns !== []) $schema->table('danbao_general_placement_link_submissions', fn (Blueprint $table): mixed => $table->dropColumn($columns));
    }
};
