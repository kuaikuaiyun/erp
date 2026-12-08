<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dingtalk_companies', function (Blueprint $table): void {
            $table->string('corp_id', 128)->nullable()->change();
            $table->string('app_key', 190)->nullable()->change();
            $table->text('app_secret')->nullable()->change();
            $table->text('redirect_uri')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('dingtalk_companies')->whereNull('corp_id')->exists()) {
            throw new RuntimeException(__('enterprise_login.company_only_rollback_blocked'));
        }

        Schema::table('dingtalk_companies', function (Blueprint $table): void {
            $table->string('corp_id', 128)->nullable(false)->change();
            $table->string('app_key', 190)->nullable(false)->change();
            $table->text('app_secret')->nullable(false)->change();
            $table->text('redirect_uri')->nullable(false)->change();
        });
    }
};
