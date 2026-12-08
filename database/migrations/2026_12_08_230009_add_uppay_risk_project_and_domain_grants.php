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
        $schema->table('uppay_risk_grants', function (Blueprint $table): void {
            $table->json('project_ids')->nullable();
            $table->json('domain_ids')->nullable();
        });
        $schema->create('uppay_risk_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 128)->unique();
        });
        $schema->create('uppay_risk_domains', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 253)->unique();
        });
        $schema->create('uppay_risk_alert_domains', function (Blueprint $table): void {
            $table->foreignId('alert_id')->constrained('uppay_risk_alerts')->cascadeOnDelete();
            $table->foreignId('domain_id')->constrained('uppay_risk_domains');
            $table->primary(['alert_id', 'domain_id']);
        });

        $db = DB::connection($this->getConnection());
        $db->table('uppay_risk_alerts')->select('id', 'dimension', 'project', 'domain', 'domains')->chunkById(200, function ($alerts) use ($db): void {
            $members = [];
            $domains = [];
            foreach ($alerts as $alert) {
                if ($alert->dimension === 'domain') {
                    $domains[] = $alert->domain;
                    continue;
                }
                $labels = json_decode($alert->domains ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                if ($labels !== [] && ! in_array('', $labels, true)) {
                    $members[$alert->id] = array_unique($labels);
                    array_push($domains, ...$labels);
                }
            }

            foreach (['projects' => $alerts->pluck('project')->all(), 'domains' => $domains] as $type => $labels) {
                foreach (array_chunk(array_unique($labels), 500) as $chunk) {
                    $db->table('uppay_risk_'.$type)->insertOrIgnore(array_map(fn ($label) => ['label' => $label], $chunk));
                }
            }
            $ids = $db->table('uppay_risk_domains')->whereIn('label', array_unique($domains))->pluck('id', 'label');
            $links = [];
            foreach ($members as $alertId => $labels) {
                foreach ($labels as $label) {
                    $links[] = ['alert_id' => $alertId, 'domain_id' => $ids[$label]];
                }
            }
            foreach (array_chunk($links, 500) as $chunk) {
                $db->table('uppay_risk_alert_domains')->insert($chunk);
            }
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('uppay_risk_alert_domains');
        $schema->dropIfExists('uppay_risk_domains');
        $schema->dropIfExists('uppay_risk_projects');
        $schema->table('uppay_risk_grants', function (Blueprint $table): void {
            $table->dropColumn(['project_ids', 'domain_ids']);
        });
    }
};

