<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->create('assistant_domain_store_operation_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('assistant_domain_store_id');
                $table->string('shop_name', 100);
                $table->string('domain', 191);
                $table->unsignedBigInteger('owner_user_id')->nullable();
                $table->string('owner_name_snapshot')->nullable();
                $table->unsignedBigInteger('operation_department_id')->nullable();
                $table->string('operation_department_name_snapshot')->nullable();
                $table->json('team');
                $table->string('region', 32)->nullable();
                $table->string('project')->nullable();
                $table->dateTime('effective_from');
                $table->dateTime('effective_to')->nullable();
                $table->string('event', 32);
                $table->string('reason')->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_name_snapshot')->nullable();
                $table->unsignedInteger('revision')->default(1);
                $table->json('revisions')->nullable();
                $table->timestamps();
                $table->unique(['assistant_domain_store_id', 'effective_from'], 'store_operation_start');
                $table->index(['project', 'effective_to'], 'store_operation_project_end');
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->dropIfExists('assistant_domain_store_operation_histories');
    }
};
