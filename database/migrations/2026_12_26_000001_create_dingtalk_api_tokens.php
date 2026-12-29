<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('dingtalk_api_tokens')) {
            return;
        }

        Schema::create('dingtalk_api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('company_id')->constrained('dingtalk_companies')->cascadeOnDelete();
            $table->foreignId('identity_id')->constrained('dingtalk_identities')->cascadeOnDelete();
            $table->foreignId('binding_id')->constrained('dingtalk_bindings')->cascadeOnDelete();
            // admin_users.id is an unsigned integer in the legacy admin schema,
            // so keep this reference compatible with the existing bindings
            // instead of adding an incompatible foreign key constraint.
            $table->unsignedBigInteger('account_id')->index();
            $table->unsignedBigInteger('company_version');
            $table->unsignedBigInteger('identity_version');
            $table->unsignedBigInteger('binding_version');
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'revoked_at']);
            $table->index(['expires_at', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dingtalk_api_tokens');
    }
};
