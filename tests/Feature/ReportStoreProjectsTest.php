<?php

namespace Tests\Feature;

use App\Portals\Fashion\OperationProjectCatalog;
use App\Portals\Fashion\ReportStoreProjects;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportStoreProjectsTest extends TestCase
{
    public function test_payments_use_project_at_payment_time_in_joined_and_separate_queries(): void
    {
        config(['app.timezone' => 'UTC', 'admin.database.connection' => 'period_test',
            'database.connections.period_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        $db = DB::connection('period_test');
        $db->statement('CREATE TABLE assistant_domain_stores (id INTEGER PRIMARY KEY, project TEXT)');
        $db->statement('CREATE TABLE assistant_domain_store_change_logs (id INTEGER PRIMARY KEY, domain_store_id INTEGER, event TEXT, changes TEXT, created_at TEXT)');
        $db->statement('CREATE TABLE payments (id INTEGER PRIMARY KEY, assistant_domain_store_id INTEGER, paid_at_utc TEXT)');
        $fashion = '单包服装项目';
        $general = '单包百货项目';
        foreach ([1 => $fashion, 2 => $general, 3 => $fashion, 4 => $general] as $id => $project) {
            $db->table('assistant_domain_stores')->insert(compact('id', 'project'));
        }
        foreach ([
            [1, '01', $fashion, $general], [1, '02', $general, $fashion],
            [2, '01', $fashion, $general], [2, '03', '单包百货', $general],
            [4, '01', $fashion, '爆款服装项目'], [4, '01', '爆款服装项目', $general],
        ] as [$store, $hour, $before, $after]) {
            $db->table('assistant_domain_store_change_logs')->insert([
                'domain_store_id' => $store, 'event' => 'updated', 'created_at' => "2026-12-01 $hour:00:00",
                'changes' => json_encode(['project' => compact('before', 'after')]),
            ]);
        }
        foreach ([1, 2, 3, 4] as $store) {
            foreach (['08:59:59', '09:00:00', '10:00:00'] as $time) {
                $db->table('payments')->insert(['assistant_domain_store_id' => $store, 'paid_at_utc' => '2026-12-01 '.$time]);
            }
        }
        $service = new ReportStoreProjects();
        foreach (['fuzhuang' => [1, 3, 4, 7, 8, 9, 10], 'danbao-general' => [2, 5, 6, 11, 12], 'baokuan-fashion' => []] as $code => $expected) {
            $project = OperationProjectCatalog::get($code);
            $from = '2026-12-01 00:00:00';
            $to = '2026-12-01 23:59:59';
            $rows = $db->table('payments as o')->join('assistant_domain_stores as s', 's.id', 'o.assistant_domain_store_id');
            $service->stores($rows, $project, 's.', $from, $to);
            $service->payments($rows, $project, $from, $to, 'o.');
            $this->assertSame($expected, $rows->orderBy('o.id')->pluck('o.id')->all());

            $all = [];
            foreach (['08', '09', '10'] as $hour) {
                $from = "2026-12-01 $hour:00:00";
                $to = "2026-12-01 $hour:59:59";
                $stores = $db->table('assistant_domain_stores');
                $service->stores($stores, $project, from: $from, to: $to);
                $orders = $db->table('payments')->whereIn('assistant_domain_store_id', $stores->pluck('id'))
                    ->whereBetween('paid_at_utc', [$from, $to]);
                $service->payments($orders, $project, $from, $to);
                array_push($all, ...$orders->pluck('id'));
            }
            sort($all);
            $this->assertSame($expected, $all);
        }
    }
}
