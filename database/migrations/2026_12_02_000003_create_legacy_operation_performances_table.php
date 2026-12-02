<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_operation_performances', function (Blueprint $table): void {
            $table->id();
            $table->string('source_system', 40)->default('performance_sql');
            $table->unsignedBigInteger('source_id');
            $table->string('project_code', 50)->index();
            $table->unsignedBigInteger('admin_user_id')->nullable()->index();
            $table->string('submitter_username', 100)->index();
            $table->string('employee_name', 100)->nullable();
            $table->string('department_name', 100)->nullable();
            $table->date('work_date')->index();
            $table->decimal('sales_usd', 18, 2)->default(0);
            $table->unsignedInteger('orders')->default(0);
            $table->decimal('roi', 12, 4)->nullable();
            $table->text('store_reference')->nullable();
            $table->string('channel', 100)->nullable();
            $table->string('team_name', 150)->nullable();
            $table->string('responsible_person', 100)->nullable();
            $table->decimal('ad_spend_usd', 18, 2)->default(0);
            $table->timestamp('source_created_at')->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->timestamps();
            $table->unique(['source_system', 'source_id'], 'legacy_performance_source_unique');
            $table->index(['project_code', 'work_date', 'admin_user_id'], 'legacy_performance_report_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_operation_performances');
    }
};
