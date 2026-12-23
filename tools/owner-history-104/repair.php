<?php

declare(strict_types=1);

namespace OwnerRepair104;

use App\Models\AssistantDomainStore;
use App\Portals\Assistant\AssistantFashionStoreAnalyticsService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use RuntimeException;
use Throwable;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

umask(0077);
require __DIR__.'/Plan.php';
$messages = require __DIR__.'/zh-CN.php';

function msg(string $key, mixed ...$args): string
{
    global $messages;
    return sprintf($messages[$key], ...$args);
}

function json(mixed $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function localTime(?string $utc): string
{
    return $utc === null ? msg('until') : gmdate('Y-m-d H:i:s', strtotime($utc.' UTC') + 28800);
}

final class Repair
{
    private const SCOPE = 'e3a9c5a66c41b08fb9a9ffa3ae7b14b6095d89575f3b0807e3e545025a050185';
    private const STORE = 'assistant_domain_stores';
    private const OLD = 'assistant_domain_store_owner_histories';
    private const OPS = 'assistant_domain_store_operation_histories';
    private const LOG = 'assistant_domain_store_change_logs';
    private const DIR = __DIR__.'/state/';
    private array $scope;
    private array $identity;

    public function __construct(private Connection $db)
    {
        $bytes = file_get_contents(__DIR__.'/scope.json');
        if (hash('sha256', $bytes) !== self::SCOPE || !config('app.key')) {
            throw new RuntimeException('package');
        }
        $this->scope = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        $this->identity = [base_path(), $db->getConfig('host'), $db->getConfig('port'), $db->getDatabaseName(),
            $db->getTablePrefix(), self::SCOPE, hash_file('sha256', __FILE__), hash_file('sha256', __DIR__.'/Plan.php'),
            hash_file('sha256', __DIR__.'/zh-CN.php')];
        echo msg('database', ...array_slice($this->identity, 0, 4)).PHP_EOL;
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            // A partial commit cannot be undone if a target uses a non-transactional engine.
            $tables = array_map(fn ($name) => $db->getTablePrefix().$name, [self::STORE, self::OLD, self::OPS, self::LOG]);
            $result = $db->selectOne(
                "SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = DATABASE()
                 AND table_name IN (?, ?, ?, ?) AND engine = 'InnoDB'", $tables, false
            );
            if ((int) $result->n !== count($tables)) {
                throw new RuntimeException('engine');
            }
        }
        if (!is_dir(self::DIR) && !mkdir(self::DIR, 0700)) {
            throw new RuntimeException('io');
        }
    }

    private function save(string $filename, string $bytes): void
    {
        $f = fopen(self::DIR.$filename, 'xb');
        if (!$f || fwrite($f, $bytes) !== strlen($bytes) || !fflush($f) || !fsync($f) || !fclose($f)) {
            throw new RuntimeException('io');
        }
    }

    private function receipt(string $name, array $data): void
    {
        $body = json([$this->identity, $data]);
        $this->save($name.'.json', json(['payload' => $body, 'signature' => hash_hmac('sha256', $body, config('app.key'))]));
    }

    private function load(string $name): array
    {
        if (!is_file(self::DIR.$name.'.json')) {
            throw new RuntimeException('ticket');
        }
        $file = json_decode(file_get_contents(self::DIR.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);
        if (!hash_equals(hash_hmac('sha256', $file['payload'], config('app.key')), $file['signature'])) {
            throw new RuntimeException('ticket');
        }
        [$identity, $body] = json_decode($file['payload'], true, flags: JSON_THROW_ON_ERROR);
        if ($identity !== $this->identity) {
            throw new RuntimeException('ticket');
        }
        return $body;
    }

    /** Batch reads always lock parents first, then operations and original assignments. */
    private function capture(array $ids, bool $lock): array
    {
        $state = array_fill_keys($ids, ['store' => [], 'ops' => [], 'old' => []]);
        foreach (['store' => self::STORE, 'ops' => self::OPS, 'old' => self::OLD] as $key => $table) {
            $column = $key === 'store' ? 'id' : 'assistant_domain_store_id';
            $query = $this->db->table($table)->useWritePdo()->whereIn($column, $ids)->orderBy($column);
            if ($key === 'store') {
                $query->select(Plan::STORE);
            } else {
                $query->orderBy('effective_from')->orderBy('id');
                if ($key === 'ops') {
                    $query->select([$column, ...Plan::OPERATIONS]);
                }
            }
            if ($lock) {
                $query->lockForUpdate();
            }
            foreach ($query->get() as $data) {
                $id = (int) $data->{$column};
                if ($key === 'store') {
                    $state[$id][$key] = Plan::fields((array) $data, Plan::STORE);
                } else {
                    $state[$id][$key][] = Plan::fields((array) $data, array_keys((array) $data));
                }
            }
        }
        return $state;
    }

    /** Count differences in the time-based lookup, separately from stored order snapshots. */
    private function impacts(array $before, array $plans): array
    {
        $result = [];
        $tables = ['logistics' => 'order_created_at', 'fashion' => 'paid_at_utc'];
        $hasFashion = $this->db->getSchemaBuilder()->hasTable('fashion_logistics_orders');
        foreach ($plans as $id => $p) {
            $result[$id] = ['logistics' => [0,0,0], 'fashion' => $hasFashion ? [0,0,0] : null];
        }
        foreach ($tables as $type => $time) {
            if ($type === 'fashion' && !$hasFashion) {
                continue;
            }
            $q = $type === 'fashion'
                ? app(AssistantFashionStoreAnalyticsService::class)->paidOrders()->toBase()
                : $this->db->table('logistics_orders');
            $q->useWritePdo()->whereIn('assistant_domain_store_id', array_keys($plans))->whereNotNull($time)
                ->select(['assistant_domain_store_id', $time]);
            foreach ($q->cursor() as $row) {
                $id = (int) $row->assistant_domain_store_id;
                $a = Plan::identity(Plan::at($before[$id]['old'], $row->$time));
                $b = Plan::identity(Plan::at($plans[$id]['rows'], $row->$time));
                ++$result[$id][$type][0];
                if ($a[0] !== $b[0]) ++$result[$id][$type][1];
                if ($a[1] !== $b[1]) ++$result[$id][$type][2];
            }
        }
        return $result;
    }

    private function timeline(array $rows): string
    {
        $parts = [];
        foreach ($rows as $r) {
            $parts[] = sprintf('#%s %s - %s %s (%s) / %s (%s)', $r['id'] ?? '+', localTime($r['effective_from']),
                localTime($r['effective_to']), $r['owner_name_snapshot'] ?? '-', $r['owner_user_id'] ?? '-',
                $r['operation_department_name_snapshot'] ?? '-', $r['operation_department_id'] ?? '-');
        }
        return implode(' | ', $parts);
    }

    private function report(string $batch, array $states, array $plans, array $skip, array $impacts): void
    {
        $tsv = msg('columns')."\n";
        $totals = [0,0,0,0];
        $groups = array_fill(1, 6, 0);
        foreach ($this->scope as $id => $spec) {
            $source = $states[$id];
            $row = [$id, $spec['store'][1], $spec['store'][2], msg($skip[$id] ?? 'ready'), msg('group'.$spec['group'])];
            if (isset($plans[$id])) {
                $p = $plans[$id];
                ++$groups[$spec['group']];
                $counts = [count($p['updates']), count($p['retire']), count($p['insert']), (int) (bool) $p['main']];
                foreach ($counts as $k => $v) $totals[$k] += $v;
                $store = $source['store'];
                $main = $p['main'] ? sprintf('%s/%s → %s/%s', $store['owner_user_id'], $store['owner_operation_department_id'] ?? '-',
                    $p['main']['owner_user_id'] ?? $store['owner_user_id'],
                    $p['main']['owner_operation_department_id'] ?? $store['owner_operation_department_id']) : '-';
                $row = [...$row, ...$counts, $main, ...$impacts[$id]['logistics'], ...($impacts[$id]['fashion'] ?? ['-','-','-']),
                    $this->timeline($source['old']), $this->timeline($p['rows']), implode(',', $p['retire'])];
                if ($p['main']) echo msg('focus', $id, $store['shop_name'], $main).PHP_EOL;
                if ($spec['group'] === 6 || $id === 1619) {
                    $last = $p['rows'][array_key_last($p['rows'])];
                    $prior = $p['rows'][count($p['rows']) - 2];
                    echo msg('handover', $id, $store['shop_name'], localTime($last['effective_from']),
                        $prior['owner_name_snapshot'], $last['owner_name_snapshot']).PHP_EOL;
                }
            } else {
                echo msg('skip', $id, msg($skip[$id])).PHP_EOL;
            }
            $tsv .= implode("\t", array_map(static function ($value) {
                $value = str_replace(["\t","\r","\n"], ' ', (string) $value);
                return preg_match('/^[=+@-]./u', $value) ? "'".$value : $value;
            }, $row))."\n";
        }
        $this->save($batch.'.tsv', "\xEF\xBB\xBF".$tsv);
        echo msg('summary', count($plans), count($skip), ...array_values($groups)).PHP_EOL;
        echo msg('changes', ...$totals).PHP_EOL;
        foreach (['logistics','fashion'] as $type) {
            $cols = array_filter(array_column($impacts, $type));
            echo ($cols ? msg('impact', msg($type), ...array_map(fn ($n) => array_sum(array_column($cols, $n)), [0,1,2]))
                : msg('unknown', msg($type))).PHP_EOL;
        }
        echo msg('report', self::DIR.$batch.'.tsv').PHP_EOL;
    }

    public function preview(): void
    {
        $batch = gmdate('Ymd-His', time() + 28800).'-'.bin2hex(random_bytes(4));
        if (in_array($this->db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->db->getPdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        }
        [$states, $plans, $skip, $impacts] = $this->db->transaction(function () {
            $states = $this->capture(array_keys($this->scope), false);
            $plans = $skip = [];
            foreach ($states as $id => $state) {
                $spec = $this->scope[$id];
                if ($why = Plan::sourceMismatch($state, $spec)) {
                    $skip[$id] = $why;
                    continue;
                }
                $plans[$id] = Plan::build($state, $spec['group']);
            }
            return [$states, $plans, $skip, $plans ? $this->impacts($states, $plans) : []];
        });
        $this->report($batch, $states, $plans, $skip, $impacts);
        if (!$skip && count($plans) === 104) {
            $this->receipt($batch.'-before', ['batch' => $batch, 'before' => array_intersect_key($states, $plans), 'impacts' => $impacts]);
            echo msg('batch', $batch, count($plans)).PHP_EOL;
        } else {
            echo msg('partial').PHP_EOL;
        }
        echo msg('dry').PHP_EOL;
    }

    private function check(bool $ok): void
    {
        if (!$ok) throw new RuntimeException('changed');
    }

    private function writeStore(array $store, array $patch, array $old, array $new, string $actor): void
    {
        if (!$patch) return;
        $id = $store['id'];
        $now = gmdate('Y-m-d H:i:s');
        $this->check($this->db->table(self::STORE)->where('id', $id)->update($patch + ['updated_at' => $now]) === 1);
        $changes = [];
        foreach (['owner_user_id' => ['owner_user', 'owner_name_snapshot'],
            'owner_operation_department_id' => ['owner_operation_department', 'operation_department_name_snapshot']] as $field => [$label, $name]) {
            if (array_key_exists($field, $patch)) {
                $changes[$label] = ['before' => $store[$field] ? $old[$name] : null, 'after' => $patch[$field] ? $new[$name] : null];
            }
        }
        $this->db->table(self::LOG)->insert(['domain_store_id' => $id, 'event' => 'updated', 'changes' => json($changes),
            'actor_id' => null, 'actor_name_snapshot' => $actor, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function write(array $state, array $plan): void
    {
        $id = $state['store']['id'];
        $query = $this->db->table(self::OLD)->where('assistant_domain_store_id', $id);
        $now = gmdate('Y-m-d H:i:s');
        foreach ($plan['updates'] as $key => $patch) {
            $this->check((clone $query)->where('id', $key)->update($patch + ['updated_at' => $now]) === 1);
        }
        if ($plan['retire']) {
            $this->check((clone $query)->whereIn('id', $plan['retire'])->delete() === count($plan['retire']));
        }
        foreach ($plan['insert'] as $row) {
            unset($row['id']);
            $this->db->table(self::OLD)->insert($row + ['actor_name_snapshot' => msg('actor'), 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->writeStore($state['store'], $plan['main'], $state['old'][array_key_last($state['old'])],
            $plan['rows'][array_key_last($plan['rows'])], msg('actor'));
    }

    private function checkResult(array $before, array $after, array $plan): void
    {
        $this->check($after['ops'] === $before['ops'] && count($after['old']) === count($plan['rows']));
        $store = array_replace($before['store'], $plan['main']);
        if ($plan['main']) $store['updated_at'] = $after['store']['updated_at'];
        $this->check($store === $after['store']);
        foreach ($plan['rows'] as $i => $row) {
            $saved = $after['old'][$i];
            $this->check(($row['id'] === null || $row['id'] === $saved['id'])
                && Plan::fields($row, Plan::EDIT) === Plan::fields($saved, Plan::EDIT));
        }
    }

    private function restore(array $before, array $after): void
    {
        $id = $before['store']['id'];
        $query = $this->db->table(self::OLD)->where('assistant_domain_store_id', $id);
        $original = array_column($before['old'], null, 'id');
        $current = array_column($after['old'], null, 'id');
        foreach (array_diff_key($current, $original) as $key => $_) {
            $this->check((clone $query)->where('id', $key)->delete() === 1);
        }
        foreach ($original as $key => $row) {
            if (!isset($current[$key])) {
                $this->db->table(self::OLD)->insert($row);
            } elseif ($current[$key] !== $row) {
                unset($row['id'], $row['assistant_domain_store_id']);
                $this->check((clone $query)->where('id', $key)->update($row) === 1);
            }
        }
        $fields = ['owner_user_id', 'owner_operation_department_id'];
        $patch = array_diff_assoc(Plan::fields($before['store'], $fields), $after['store']);
        $this->writeStore($after['store'], $patch, $after['old'][array_key_last($after['old'])],
            $before['old'][array_key_last($before['old'])], msg('restore'));
    }

    public function process(string $mode, string $batch, int $count): void
    {
        if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/D', $batch)) throw new RuntimeException('ticket');
        $ticket = $this->load($batch.'-before');
        $before = $ticket['before'];
        $ids = array_keys($before);
        $this->check($ticket['batch'] === $batch && count($ids) === 104 && $ids === array_keys($this->scope));
        if ($mode !== 'verify' && count($ids) !== $count) throw new RuntimeException('ticket');
        $plans = [];
        foreach ($before as $id => $state) {
            $this->check(Plan::sourceMismatch($state, $this->scope[$id]) === null);
            $plans[$id] = Plan::build($state, $this->scope[$id]['group']);
        }
        $after = [];
        if ($mode !== 'apply') {
            $receipt = $this->load($batch.'-after');
            $this->check($receipt['batch'] === $batch);
            $after = $receipt['after'];
            foreach ($ids as $id) $this->checkResult($before[$id], $after[$id], $plans[$id]);
        }

        if ($mode === 'verify') {
            $this->check($this->db->transaction(fn () => $this->capture($ids, false)) === $after);
            echo msg('verified', count($ids)).PHP_EOL;
            return;
        }

        // Check order impacts outside the write transaction. Never modify or lock an order.
        if ($mode === 'apply') {
            $this->check(!file_exists(self::DIR.$batch.'-after.json'));
            $this->check($this->impacts($before, $plans) === $ticket['impacts']);
        }

        $this->db->transaction(function () use ($mode, $ids, $batch, $before, $plans, $after) {
            $this->check($this->capture($ids, true) === ($mode === 'apply' ? $before : $after));
            foreach ($ids as $id) {
                if ($mode === 'apply') $this->write($before[$id], $plans[$id]);
                else $this->restore($before[$id], $after[$id]);
            }
            $actual = $this->capture($ids, true);
            if ($mode === 'apply') {
                foreach ($ids as $id) $this->checkResult($before[$id], $actual[$id], $plans[$id]);
                // A receipt alone does not prove commit. verify checks committed rows.
                $this->receipt($batch.'-after', ['batch' => $batch, 'after' => $actual]);
            } else {
                foreach ($ids as $id) {
                    // Compensating store edits retain a fresh timestamp and an audit log.
                    $before[$id]['store']['updated_at'] = $actual[$id]['store']['updated_at'];
                }
                $this->check($before === $actual);
            }
        });
        echo msg($mode, count($ids)).PHP_EOL;
    }
}

try {
    $mode = $argv[1] ?? 'preview';
    $args = ['preview' => 2, 'apply' => 4, 'verify' => 3, 'rollback' => 4];
    if (!isset($args[$mode]) || ($argc !== $args[$mode] && $argc !== 1)
        || ($argc === 4 && $argv[3] !== '104')) {
        throw new RuntimeException('usage');
    }
    $root = getcwd();
    if (!is_file($root.'/vendor/autoload.php') || !is_file($root.'/bootstrap/app.php')) {
        throw new RuntimeException('usage');
    }
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $repair = new Repair((new AssistantDomainStore)->getConnection());
    if ($mode === 'preview') $repair->preview();
    else $repair->process($mode, $argv[2], (int) ($argv[3] ?? 0));
} catch (Throwable $e) {
    $reason = $messages[$e->getMessage()] ?? get_class($e).' ('.$e->getCode().') '.basename($e->getFile()).':'.$e->getLine();
    fwrite(STDERR, msg('stop', $reason).PHP_EOL);
    exit(1);
}
