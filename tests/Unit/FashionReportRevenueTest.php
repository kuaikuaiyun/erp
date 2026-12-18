<?php

namespace Tests\Unit;

use App\Models\FashionLogisticsOrder;
use PDO;
use PHPUnit\Framework\TestCase;

class FashionReportRevenueTest extends TestCase
{
    public function test_only_danbao_general_nbc_and_shopyy_use_the_transaction_amount(): void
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

        $sql = FashionLogisticsOrder::reportRevenueSql('danbao-general', aliased: true);
        self::assertSame([43.87, 43.87, 0, null, null, null, 80.86, 80.86],
            $db->query("SELECT {$sql} FROM orders ORDER BY rowid")->fetchAll(PDO::FETCH_COLUMN));
        $sql = FashionLogisticsOrder::reportRevenueSql('danbao-general');
        self::assertSame([8, 249.46], $db->query("SELECT COUNT(*), ROUND(SUM({$sql}), 2) FROM orders")->fetch(PDO::FETCH_NUM));
        foreach (['baokuan-general', 'fuzhuang', 'baokuan-fashion'] as $project) {
            self::assertSame('orders.total_amount', FashionLogisticsOrder::reportRevenueSql($project, aliased: true));
        }
    }
}
