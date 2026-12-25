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
        if (! $schema->hasTable('assistant_operation_manuals')) {
            return;
        }

        $schema->table('assistant_operation_manuals', function (Blueprint $table): void {
            $table->string('portal_code', 50)->default('zhuli')->after('id')->index();
            $table->string('category', 100)->nullable()->after('portal_code')->index();
            $table->unsignedInteger('sort_order')->default(0)->after('category');
        });
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('assistant_operation_manuals')) {
            return;
        }

        $schema->table('assistant_operation_manuals', function (Blueprint $table): void {
            $table->dropIndex(['portal_code']);
            $table->dropIndex(['category']);
            $table->dropColumn(['portal_code', 'category', 'sort_order']);
        });
    }
};
