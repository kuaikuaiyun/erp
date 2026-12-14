<?php

use App\Portals\Uppay\RiskRemediation;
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
        $schema = Schema::connection($this->getConnection());
        $schema->create('uppay_risk_remediation_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_key', 64)->unique();
            $table->string('project_key', 64)->index();
            $table->string('project', 191);
            $table->string('domain', 253);
            $table->json('scope_links');
        });
        $schema->create('uppay_risk_remediation_links', function (Blueprint $table): void {
            $table->foreignId('group_id')->constrained('uppay_risk_remediation_groups', indexName: 'uppay_rr_link_group_fk');
            foreach (['domain', 'team', 'region'] as $field) {
                $table->string($field.'_key', 64)->nullable();
            }
        });
        $schema->create('uppay_risk_remediation_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained('uppay_risk_remediation_groups', indexName: 'uppay_rr_case_group_fk');
            $table->unsignedBigInteger('previous_id')->nullable();
            $table->string('status', 12);
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->string('assignee_name', 191)->nullable();
            $table->date('first_alert_on');
            $table->date('last_alert_on');
            $table->date('review_after')->nullable();
            $table->date('closed_through')->nullable();
            $table->timestamps();
            $table->index(['status', 'last_alert_on'], 'uppay_rr_case_status_date');
        });
        $schema->create('uppay_risk_remediation_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('uppay_risk_remediation_cases', indexName: 'uppay_rr_check_case_fk');
            $table->string('event_key', 64)->unique();
            $table->string('slot_key', 64);
            $table->unsignedTinyInteger('period');
            $table->unsignedBigInteger('check_id');
            $table->string('revision', 64);
            $table->date('covered_through');
            $table->string('status', 30);
            $table->json('source_data');
            $table->boolean('is_current')->default(true);
            $table->timestamp('created_at');
            $table->index(['period', 'is_current'], 'uppay_rr_check_current');
            $table->index(['case_id', 'slot_key', 'status'], 'uppay_rr_check_slot');
        });
        $schema->create('uppay_risk_remediation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('uppay_risk_remediation_cases', indexName: 'uppay_rr_event_case_fk');
            $table->unsignedBigInteger('actor_id');
            $table->string('actor_name', 191);
            $table->string('action', 20);
            $table->text('note')->nullable();
            $table->json('review_check_ids')->nullable();
            $table->timestamp('created_at');
        });
        $schema->create('uppay_risk_remediation_imports', function (Blueprint $table): void {
            $table->unsignedTinyInteger('period');
            $table->string('revision', 64);
            $table->primary(['period', 'revision']);
        });

        $db = DB::connection($this->getConnection());
        $portal = $db->table('portals')->where('code', 'uppay')->value('id');
        if ($portal) {
            $parent = $db->table('portal_menus')->where('portal_id', $portal)->where('code', 'uppay_risk')->value('id');
            $db->table('portal_menus')->insertOrIgnore([
                'portal_id' => $portal, 'parent_id' => $parent ?? 0, 'code' => 'uppay_risk_remediation',
                'title' => '整改台账', 'title_key' => '', 'path' => '/uppay/risk/remediation', 'icon' => 'fa-circle-o',
                'sort' => 95, 'is_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $store = app(RiskStore::class);
        foreach (RiskStore::PERIODS as $period) {
            $db->transaction(function () use ($store, $period): void {
                $snapshot = $store->displaySnapshots()->where('period', $period)->lockForUpdate()->first();
                if ($snapshot?->revision !== null) {
                    app(RiskRemediation::class)->recordPublication($period, $snapshot->revision,
                        json_decode($snapshot->accounts, true, flags: JSON_THROW_ON_ERROR));
                }
            }, 3);
        }
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        foreach (['imports', 'events', 'checks', 'cases', 'links', 'groups'] as $table) {
            $schema->dropIfExists('uppay_risk_remediation_'.$table);
        }
        $db = DB::connection($this->getConnection());
        $portal = $db->table('portals')->where('code', 'uppay')->value('id');
        $db->table('portal_menus')->where('portal_id', $portal)->where('code', 'uppay_risk_remediation')->delete();
    }
};
