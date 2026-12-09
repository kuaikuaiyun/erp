<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('portal_members', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('portal_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('granted_by');
            $table->timestamps();
            $table->unique(['portal_id', 'user_id']);
            $table->index(['user_id', 'portal_id']);
        });
    }

    public function down(): void
    {
        if (DB::connection($this->getConnection())->table('portal_members')->exists()) {
            throw new RuntimeException(__('portal.validation.member_migration_has_grants'));
        }

        Schema::connection($this->getConnection())->dropIfExists('portal_members');
    }
};
