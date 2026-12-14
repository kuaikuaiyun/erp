<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        foreach (['groups', 'checks'] as $name) {
            $schema->table('uppay_risk_remediation_'.$name, function (Blueprint $table) use ($name): void {
                $table->string('channel', 16)->default('ye');
                if ($name === 'checks') $table->index(['channel', 'period', 'is_current'], 'uppay_rr_check_channel_current');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->table('uppay_risk_remediation_checks', function (Blueprint $table): void {
            $table->dropIndex('uppay_rr_check_channel_current');
            $table->dropColumn('channel');
        });
        $schema->table('uppay_risk_remediation_groups', fn (Blueprint $table) => $table->dropColumn('channel'));
    }
};
