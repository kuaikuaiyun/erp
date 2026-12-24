<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if ($schema->hasTable('danbao_general_placement_link_submissions')) {
            return;
        }

        $schema->create('danbao_general_placement_link_submissions', function (Blueprint $table): void {
            $table->id();
            $table->string('report_no', 64)->unique();
            $table->string('placement_link', 2048);
            $table->unsignedInteger('submitter_id');
            $table->string('submitter_name', 100);
            $table->unsignedInteger('submitter_department_id')->nullable();
            $table->string('submitter_department_name', 100)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->text('review_remark')->nullable();
            $table->unsignedInteger('reviewer_id')->nullable();
            $table->string('reviewer_name', 100)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index('submitter_id', 'dg_link_submitter_index');
            $table->index('submitter_department_id', 'dg_link_department_index');
            $table->index('reviewer_id', 'dg_link_reviewer_index');
            $table->index('status', 'dg_link_status_index');
            $table->index(['submitter_id', 'status'], 'dg_link_submitter_status_index');
        });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->dropIfExists('danbao_general_placement_link_submissions');
    }
};
