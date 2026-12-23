<?php

namespace App\Portals\Fashion;

use App\Models\AssistantDomainStoreChangeLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** One snapshot per report request, shared by all project sections. */
final class ReportStoreProjects
{
    private ?array $periods = null;

    private const OLD_NAMES = [
        'fuzhuang' => ['单包服装', '深圳单包服装', 'shopline单包服装项目', '索引单包服装项目'],
        'danbao-general' => ['深圳单包百货'],
        'baokuan-general' => ['爆款百货', '深圳爆款百货'],
        'baokuan-fashion' => ['爆款服装'],
    ];

    // Keep current bindings for advertising and operator selection. Include
    // former stores only when their project period overlaps the requested range.
    public function stores(Builder|EloquentBuilder $query, array $project, string $prefix = '', ?string $from = null, ?string $to = null): void
    {
        $ids = [];
        foreach ($this->periods($project) as $id => $windows) {
            foreach ($windows as [$start, $end]) {
                if (($from === null || $end === null || $end > $from)
                    && ($to === null || $start === null || $start <= $to)) {
                    $ids[] = $id;
                    break;
                }
            }
        }
        $query->where(function ($q) use ($prefix, $project, $ids) {
            $q->whereIn(DB::raw("TRIM({$prefix}project)"), OperationProjectCatalog::storeProjectNames($project));
            if ($ids) {
                $q->orWhereIntegerInRaw($prefix.'id', $ids);
            }
        });
    }

    /** Apply after restricting to candidate stores. Half-open intervals prevent duplicate orders. */
    public function payments(Builder|EloquentBuilder $query, array $project, string $from, string $to, string $prefix = ''): void
    {
        // Most queries fall entirely before or after a transfer. Only generate
        // timestamp predicates for stores changing project within this range.
        $periods = [];
        foreach ($this->periods($project) as $id => $windows) {
            $periods[$id] = [];
            foreach ($windows as [$start, $end]) {
                if (($end !== null && $end <= $from) || ($start !== null && $start > $to)) {
                    continue;
                }
                if (($start === null || $start <= $from) && ($end === null || $end > $to)) {
                    unset($periods[$id]);
                    break;
                }
                $periods[$id][] = [$start, $end];
            }
        }
        if (! $periods) {
            return;
        }
        $store = $prefix.'assistant_domain_store_id';
        $paid = $prefix.'paid_at_utc';
        $query->where(function ($q) use ($periods, $store, $paid) {
            $q->whereIntegerNotInRaw($store, array_keys($periods));
            foreach ($periods as $id => $windows) {
                foreach ($windows as [$start, $end]) {
                    $q->orWhere(function ($window) use ($id, $store, $paid, $start, $end) {
                        $window->where($store, $id);
                        if ($start !== null) {
                            $window->where($paid, '>=', $start);
                        }
                        if ($end !== null) {
                            $window->where($paid, '<', $end);
                        }
                    });
                }
            }
        });
    }

    private function periods(array $project): array
    {
        if (! isset(self::OLD_NAMES[$project['code']])) {
            return [];
        }
        $this->periods ??= $this->loadPeriods();

        return $this->periods[$project['code']] ?? [];
    }

    private function loadPeriods(): array
    {
        $codes = [];
        foreach (OperationProjectCatalog::all() as $code => $project) {
            foreach (array_merge(OperationProjectCatalog::storeProjectNames($project), self::OLD_NAMES[$code] ?? []) as $name) {
                $codes[$name] = $code;
            }
        }
        $logs = AssistantDomainStoreChangeLog::query()->from('assistant_domain_store_change_logs as log')
            ->join('assistant_domain_stores as s', 's.id', '=', 'log.domain_store_id')
            ->where('log.event', 'updated')->whereNotNull('log.created_at')->whereJsonContainsKey('log.changes->project')
            ->orderByDesc('log.created_at')->orderByDesc('log.id')
            ->toBase()->get(['log.domain_store_id', 'log.created_at', 's.project',
                'log.changes->project->before as old_name', 'log.changes->project->after as new_name']);

        $periods = [];
        // Walk backwards from the current binding. The first change after a
        // payment supplies its previous project, even for A -> B -> A.
        $next = [];
        foreach ($logs as $log) {
            $before = trim((string) $log->old_name);
            $after = trim((string) $log->new_name);
            if (in_array($before, ['', 'null'], true) || in_array($after, ['', 'null'], true)) {
                continue;
            }
            $old = $codes[$before] ?? null;
            $new = $codes[$after] ?? null;
            if ($old === $new) {
                continue;
            }
            $id = (int) $log->domain_store_id;
            // Logs use application time, paid_at_utc actually contains Shanghai wall time.
            $at = CarbonImmutable::parse($log->created_at, config('app.timezone'))->setTimezone('Asia/Shanghai')->toDateTimeString();
            [$code, $end] = $next[$id] ?? [$codes[trim((string) $log->project)] ?? null, null];
            if ($code !== null && $end !== $at) {
                $periods[$code][$id][] = [$at, $end];
            }
            $next[$id] = [$old, $at];
        }
        foreach ($next as $id => [$code, $end]) {
            if ($code !== null) {
                $periods[$code][$id][] = [null, $end];
            }
        }

        return $periods;
    }
}
