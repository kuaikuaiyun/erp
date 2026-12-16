<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_collection_portal_bindings', function (Blueprint $table): void {
            $table->foreignId('company_id')->constrained('dingtalk_companies')->cascadeOnDelete();
            $table->string('portal_code', 40);
            $table->string('project_key', 64);
            $table->primary(['company_id', 'portal_code', 'project_key']);
        });

        foreach (['fuzhuang', 'danbao-general'] as $portal) {
            DB::table('payment_collection_portal_bindings')->insertUsing(
                ['company_id', 'portal_code', 'project_key'],
                DB::table('payment_collection_company_bindings')->select('company_id')
                    ->selectRaw('? AS portal_code', [$portal])->addSelect('project_key')
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_collection_portal_bindings');
    }
};
