<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);
        if ($schema->hasTable('assistant_advertising_accounts') && $schema->hasColumn('assistant_advertising_accounts', 'timezone')) {
            $db->statement('ALTER TABLE assistant_advertising_accounts MODIFY timezone VARCHAR(20) NULL DEFAULT NULL');
            // Earlier backfills used -08:00 as a technical default, not a value entered by a user.
            $db->table('assistant_advertising_accounts')->where('timezone', '-08:00')->update(['timezone'=>null]);
        }
        if ($schema->hasTable('fashion_ad_spend_entries') && $schema->hasColumn('fashion_ad_spend_entries', 'timezone')) {
            $db->statement('ALTER TABLE fashion_ad_spend_entries MODIFY timezone VARCHAR(20) NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);
        if ($schema->hasTable('assistant_advertising_accounts')) {
            $db->table('assistant_advertising_accounts')->whereNull('timezone')->update(['timezone'=>'-08:00']);
            $db->statement("ALTER TABLE assistant_advertising_accounts MODIFY timezone VARCHAR(20) NOT NULL DEFAULT '-08:00'");
        }
        if ($schema->hasTable('fashion_ad_spend_entries')) {
            $db->table('fashion_ad_spend_entries')->whereNull('timezone')->update(['timezone'=>'-08:00']);
            $db->statement("ALTER TABLE fashion_ad_spend_entries MODIFY timezone VARCHAR(20) NOT NULL DEFAULT '-08:00'");
        }
    }
};
