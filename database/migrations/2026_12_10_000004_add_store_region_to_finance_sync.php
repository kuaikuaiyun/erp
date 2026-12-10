<?php

use App\Services\FinanceSync\FinanceSyncCatalog as Catalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const TRIGGER = 'fs_assistant_domain_stores_region_update';

    public function getConnection()
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $db = Catalog::connection();
        $grammar = $db->getQueryGrammar();
        $stores = $grammar->wrapTable(Catalog::table('stores'));
        $pending = $grammar->wrapTable(Catalog::PENDING);
        $trigger = $grammar->wrap(self::TRIGGER);
        $sqlite = $db->getDriverName() === 'sqlite';
        $difference = $sqlite
            ? 'OLD.region COLLATE BINARY IS NOT NEW.region COLLATE BINARY'
            : 'NOT (BINARY OLD.region <=> BINARY NEW.region)';
        $from = $sqlite ? '' : ' FROM DUAL';
        $upsert = $sqlite ? 'ON CONFLICT(resource, source_id) DO UPDATE SET revision = revision + 1'
            : 'ON DUPLICATE KEY UPDATE revision = revision + 1';

        // Leave the original store triggers in place and enqueue only this additional field's changes.
        $db->unprepared("DROP TRIGGER IF EXISTS $trigger");
        $db->unprepared("CREATE TRIGGER $trigger AFTER UPDATE ON $stores FOR EACH ROW BEGIN
            INSERT INTO $pending (resource, source_id, revision)
            SELECT 'stores', NEW.id, 1$from WHERE $difference $upsert;
        END");

        // Give existing stores new publication versions without rotating their saved cursors.
        $db->statement("INSERT INTO $pending (resource, source_id, revision)
            SELECT 'stores', id, 1 FROM $stores WHERE id IS NOT NULL ORDER BY id $upsert");
    }

    public function down(): void
    {
        $db = Catalog::connection();
        $trigger = $db->getQueryGrammar()->wrap(self::TRIGGER);
        $db->unprepared("DROP TRIGGER IF EXISTS $trigger");
    }
};
