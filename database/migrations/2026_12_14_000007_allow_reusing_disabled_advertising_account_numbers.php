<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLE = 'assistant_advertising_accounts';
    private const ORIGINAL = 'assistant_ad_accounts_department_number_unique';
    private const ACTIVE = 'assistant_ad_accounts_active_number_unique';

    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $table = $db->getQueryGrammar()->wrapTable(self::TABLE);
        if ($db->getDriverName() === 'sqlite') {
            $db->transaction(function () use ($db, $table) {
                $db->statement('CREATE UNIQUE INDEX '.self::ACTIVE." ON {$table} (assistant_department_id, account_number) WHERE is_enabled = 1");
                $db->statement('DROP INDEX '.self::ORIGINAL);
            });
            return;
        }

        // MySQL 唯一索引允许多个 NULL，停用记录保留原编号且不占用启用名额。
        $db->statement("ALTER TABLE {$table}
            ADD COLUMN active_number_guard TINYINT GENERATED ALWAYS AS (IF(is_enabled = 1, 1, NULL)) STORED,
            ADD UNIQUE INDEX ".self::ACTIVE." (assistant_department_id, account_number, active_number_guard),
            DROP INDEX ".self::ORIGINAL);
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $table = $db->getQueryGrammar()->wrapTable(self::TABLE);
        if ($db->table(self::TABLE)->groupBy('assistant_department_id', 'account_number')
            ->select('assistant_department_id', 'account_number')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('已有广告账号编号被复用，请先核对同部门重复编号再回滚，历史记录已保留。');
        }

        if ($db->getDriverName() === 'sqlite') {
            $db->transaction(function () use ($db, $table) {
                $db->statement('CREATE UNIQUE INDEX '.self::ORIGINAL." ON {$table} (assistant_department_id, account_number)");
                $db->statement('DROP INDEX '.self::ACTIVE);
            });
            return;
        }

        $db->statement("ALTER TABLE {$table}
            ADD UNIQUE INDEX ".self::ORIGINAL." (assistant_department_id, account_number),
            DROP INDEX ".self::ACTIVE.",
            DROP COLUMN active_number_guard");
    }
};
