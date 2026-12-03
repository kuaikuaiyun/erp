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
        if (! $schema->hasTable('daily_purchase_renewals')) return;

        $missingId = ! $schema->hasColumn('daily_purchase_renewals', 'assistant_project_id');
        $missingName = ! $schema->hasColumn('daily_purchase_renewals', 'project_name');
        if (! $missingId && ! $missingName) return;

        $schema->table('daily_purchase_renewals', function (Blueprint $table) use ($missingId, $missingName): void {
            if ($missingId) $table->unsignedBigInteger('assistant_project_id')->nullable()->index()->after('operation_department_name');
            if ($missingName) $table->string('project_name')->nullable()->after('assistant_project_id');
        });
    }

    public function down(): void
    {
        // Submitted business data is intentionally preserved.
    }
};
