<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        $schema->create('assistant_store_team_regions', function (Blueprint $table): void {
            $table->string('team', 100)->primary();
            $table->string('region', 20);
        });
        $schema->table('assistant_domain_stores', function (Blueprint $table): void {
            $table->string('region', 20)->nullable()->index();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        $schema->table('assistant_domain_stores', function (Blueprint $table): void {
            $table->dropIndex(['region']);
            $table->dropColumn('region');
        });
        $schema->dropIfExists('assistant_store_team_regions');
    }
};
