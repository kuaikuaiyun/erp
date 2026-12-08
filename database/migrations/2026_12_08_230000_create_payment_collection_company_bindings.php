<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_collection_company_bindings', function (Blueprint $table): void {
            $table->foreignId('company_id')->constrained('dingtalk_companies')->cascadeOnDelete();
            $table->string('project_key', 64)->index();
            $table->primary(['company_id', 'project_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_collection_company_bindings');
    }
};
