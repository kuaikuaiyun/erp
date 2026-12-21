<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        $schema->table('daily_account_openings', function (Blueprint $table) {
            $table->string('domain', 253)->nullable();
        });
        $schema->create('daily_account_opening_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_account_opening_id')->constrained('daily_account_openings')->cascadeOnDelete();
            $table->unsignedBigInteger('author_id');
            $table->string('author_name');
            $table->string('side', 16);
            $table->text('body');
            $table->timestamps();
            $table->index(['daily_account_opening_id', 'id']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        $schema->dropIfExists('daily_account_opening_comments');
        $schema->table('daily_account_openings', function (Blueprint $table) {
            $table->dropColumn('domain');
        });
    }
};
