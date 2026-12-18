<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('uppay_dispute_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 100);
            $table->string('transaction_no', 100);
            $table->char('fingerprint', 64)->unique();
            $table->string('status', 16)->default('pending');
            $table->unsignedBigInteger('dispute_id')->nullable()->index();
            $table->timestamp('created_at');
            $table->timestamp('matched_at')->nullable();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        if ($schema->hasTable('uppay_dispute_receipts') &&
            $schema->getConnection()->table('uppay_dispute_receipts')->exists()) {
            throw new RuntimeException('Cannot discard received dispute notifications.');
        }
        $schema->dropIfExists('uppay_dispute_receipts');
    }
};
