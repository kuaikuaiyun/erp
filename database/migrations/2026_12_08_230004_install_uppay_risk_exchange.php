<?php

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
        $schema = Schema::connection($this->getConnection());
        $schema->create('uppay_risk_batches', function (Blueprint $table): void {
            $table->unsignedTinyInteger('period')->primary();
            $table->unsignedBigInteger('source_id')->default(0);
            $table->string('payload_hash', 64)->nullable();
            $table->date('orders_from')->nullable();
            $table->date('orders_to')->nullable();
            $table->timestamp('received_at')->nullable();
        });
        $schema->create('uppay_risk_regions', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 96)->unique();
        });
        $schema->create('uppay_risk_alerts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('period');
            $table->unsignedBigInteger('region_id')->nullable();
            $table->unsignedBigInteger('team_id')->nullable();
            $table->string('team_label', 128)->default('');
            $table->string('domain', 253);
            $table->string('project', 128);
            $table->string('currency', 12);
            $table->string('status', 8);
            $table->unsignedInteger('orders');
            $table->unsignedInteger('settled');
            $table->decimal('ratio', 28, 12);
            $table->decimal('yellow_line', 28, 12);
            $table->decimal('red_line', 28, 12);
            $table->index(['period', 'region_id', 'team_id'], 'uppay_risk_alert_scope');
            $table->index(['period', 'team_id'], 'uppay_risk_alert_team');
        });
        $schema->create('uppay_risk_grants', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->json('region_ids');
            $table->json('team_ids');
            $table->timestamps();
        });

        $db = DB::connection($this->getConnection());
        $portalId = $db->table('portals')->where('code', 'uppay')->value('id');
        $now = now();
        foreach ([10, 20, 30, 60, 90] as $period) {
            $db->table('uppay_risk_batches')->insert(['period' => $period]);
            if ($portalId) {
                $this->installMenu($db, $portalId, 'uppay_risk_'.$period, $period.'天', '/uppay/risk/'.$period, $period, $now);
            }
        }
        if ($portalId) {
            $this->installMenu($db, $portalId, 'uppay_risk_permissions', '权限配置', '/uppay/risk-permissions', 100, $now);
        }
    }

    private function installMenu($db, int $portalId, string $code, string $title, string $path, int $sort, $now): void
    {
        // Keep the installation idempotent for projects that added the period menus manually.
        if ($db->table('portal_menus')->where('portal_id', $portalId)->where('path', $path)->exists()) return;
        $db->table('portal_menus')->insertOrIgnore([
            'portal_id' => $portalId, 'parent_id' => 0, 'code' => $code, 'title' => $title, 'title_key' => 'portal.'.$code,
            'path' => $path, 'icon' => 'fa-shield', 'sort' => $sort, 'is_enabled' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $db->table('portal_menus')->where('portal_id', $db->table('portals')->where('code', 'uppay')->value('id'))
            ->whereIn('code', ['uppay_risk_10', 'uppay_risk_20', 'uppay_risk_30', 'uppay_risk_60', 'uppay_risk_90', 'uppay_risk_permissions'])->delete();
        $schema = Schema::connection($this->getConnection());
        foreach (['uppay_risk_alerts', 'uppay_risk_batches', 'uppay_risk_grants', 'uppay_risk_regions'] as $table) {
            $schema->dropIfExists($table);
        }
    }
};
