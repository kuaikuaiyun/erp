<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection'))->table(config('admin.database.users_table'), function (Blueprint $table): void {
            $table->string('third_party_alias', 100)->nullable()->after('name')->comment('第三方系统花名');
        });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection'))->table(config('admin.database.users_table'), function (Blueprint $table): void {
            $table->dropColumn('third_party_alias');
        });
    }
};
