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

        if ($schema->hasTable('assistant_operation_misc_fees')) {
            return;
        }

        $schema->create('assistant_operation_misc_fees', function (Blueprint $table): void {
            $table->id();
            $table->string('project_code', 50)->index();
            $table->unsignedBigInteger('operator_user_id')->index();
            $table->date('fee_date')->index();
            $table->decimal('amount_rmb', 18, 2);
            $table->decimal('exchange_rate', 12, 4);
            $table->decimal('amount_usd', 18, 2);
            $table->string('remark', 1000)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['project_code', 'operator_user_id', 'fee_date'], 'assistant_operation_misc_fees_unique');
        });
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        Schema::connection($connection)->dropIfExists('assistant_operation_misc_fees');
    }
};
