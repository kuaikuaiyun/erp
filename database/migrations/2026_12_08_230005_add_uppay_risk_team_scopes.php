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
        $schema->create('uppay_risk_teams', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_key', 80)->unique();
            $table->string('label', 128);
            $table->unsignedBigInteger('department_id')->nullable();
        });
        $schema->table('uppay_risk_alerts', function (Blueprint $table): void {
            $table->unsignedBigInteger('team_scope_id')->nullable();
            $table->string('dimension', 16)->default('domain');
            $table->string('owner', 128)->default('');
            $table->json('domains')->nullable();
            $table->unsignedInteger('peers')->nullable();
            $table->decimal('median', 28, 12)->nullable();
            $table->decimal('trimmed_mean', 28, 12)->nullable();
            $table->index(['period', 'team_scope_id'], 'uppay_risk_team_scope');
        });

        $db = DB::connection($this->getConnection());
        $scopes = $db->table('uppay_risk_teams');
        foreach ($db->table(config('admin.database.roles_table'))->where('slug', '!=', 'administrator')->get(['id', 'name']) as $team) {
            $scopes->insert(['scope_key' => 'department:'.$team->id, 'label' => $team->name, 'department_id' => $team->id]);
        }
        $byDepartment = $scopes->whereNotNull('department_id')->pluck('id', 'department_id');
        $db->table('uppay_risk_grants')->orderBy('user_id')->chunkById(200, function ($grants) use ($db, $byDepartment): void {
            foreach ($grants as $grant) {
                $ids = json_decode($grant->team_ids, true, flags: JSON_THROW_ON_ERROR);
                $mapped = [];
                foreach ($ids as $id) {
                    if (isset($byDepartment[$id])) $mapped[] = $byDepartment[$id];
                }
                if ($ids !== [] && $mapped === []) {
                    $db->table('uppay_risk_grants')->where('user_id', $grant->user_id)->delete();
                } elseif ($ids !== []) {
                    $db->table('uppay_risk_grants')->where('user_id', $grant->user_id)->update(['team_ids' => json_encode($mapped, JSON_THROW_ON_ERROR)]);
                }
            }
        }, 'user_id');
        foreach ($db->table('uppay_risk_alerts')->distinct()->get(['team_id', 'team_label']) as $team) {
            $label = trim($team->team_label);
            if ($label === '') continue;
            $id = $byDepartment[$team->team_id] ?? null;
            if ($id === null) {
                $key = 'group:'.hash('sha256', $label);
                $db->table('uppay_risk_teams')->insertOrIgnore(['scope_key' => $key, 'label' => $label]);
                $id = $db->table('uppay_risk_teams')->where('scope_key', $key)->value('id');
            }
            $db->table('uppay_risk_alerts')->where('team_id', $team->team_id)
                ->where('team_label', $team->team_label)->update(['team_scope_id' => $id]);
        }
    }

    public function down(): void
    {
        // This first version of the exchange has no live rollback contract.
        // Preserve configured grants and scopes when rolling back application code.
    }
};
