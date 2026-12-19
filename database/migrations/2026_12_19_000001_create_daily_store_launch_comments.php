<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->create('daily_store_launch_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('daily_store_launch_id')->constrained('daily_store_launches')->cascadeOnDelete();
                $table->unsignedBigInteger('author_id');
                $table->string('author_name');
                $table->string('side', 16);
                $table->text('body');
                $table->timestamps();
                $table->index(['daily_store_launch_id', 'id']);
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->dropIfExists('daily_store_launch_comments');
    }
};
