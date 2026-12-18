<?php

namespace Tests\Unit;

use App\Models\FashionLogisticsOrder;
use PDO;
use PHPUnit\Framework\TestCase;

class FashionReportRevenueTest extends TestCase
{
    public function test_both_general_projects_use_transaction_amount_only_for_nbc_and_shopyy(): void
    {
        $db = new PDO('sqlite::memory:');
        // SQLite JSON_EXTRACT already returns unquoted strings.
        $db->sqliteCreateFunction('JSON_UNQUOTE', static fn ($value) => $value);
        $db->sqliteCreateFunction('REGEXP', static fn ($pattern, $value) => preg_match('/'.$pattern.'/', (string) $value));
        $db->exec('CREATE TABLE orders (source_platform TEXT, total_amount NUMERIC, source_payload TEXT)');
        $insert = $db->prepare('INSERT INTO orders VALUES (?, 80.86, ?)');
        foreach ([
            ['nbc', '{"transaction":{"amount":43.87},"current_promotion_price":-36.99}'],
            [' ShopYY ', '{"transaction":{"amount":"43.8700"}}'],
            ['nbc', '{"transaction":{"amount":0}}'],
            ['nbc', '{}'],
            ['nbc', '{"transaction":{"amount":"invalid"}}'],
            ['nbc', 'invalid json'],
            ['shopline', '{"transaction":{"amount":43.87}}'],
            ['xshoppy', null],
        ] as $row) {
            $insert->execute($row);
        }

        foreach (['danbao-general', 'baokuan-general'] as $project) {
            $sql = FashionLogisticsOrder::reportRevenueSql($project, aliased: true);
            self::assertSame([43.87, 43.87, 0, null, null, null, 80.86, 80.86],
                $db->query("SELECT {$sql} FROM orders ORDER BY rowid")->fetchAll(PDO::FETCH_COLUMN));
            $sql = FashionLogisticsOrder::reportRevenueSql($project);
            self::assertSame([8, 249.46], $db->query("SELECT COUNT(*), ROUND(SUM({$sql}), 2) FROM orders")->fetch(PDO::FETCH_NUM));
        }
        foreach (['fuzhuang', 'baokuan-fashion'] as $project) {
            self::assertSame('orders.total_amount', FashionLogisticsOrder::reportRevenueSql($project, aliased: true));
        }
    }
}
