<?php

use App\Portals\Uppay\RiskStore;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('uppay_risk_display_snapshots', function (Blueprint $table): void {
            $table->unsignedTinyInteger('period')->primary();
            $table->unsignedBigInteger('check_id')->nullable();
            $table->string('revision', 64)->nullable();
            $table->longText('accounts')->nullable();
        });

        DB::connection($this->getConnection())->table('uppay_risk_display_snapshots')->insert(
            array_map(static fn (int $period): array => ['period' => $period], RiskStore::PERIODS),
        );
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('uppay_risk_display_snapshots');
    }
};
