<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $this->setBrowseEnabled(false);
    }

    public function down(): void
    {
        $this->setBrowseEnabled(true);
    }

    private function setBrowseEnabled(bool $enabled): void
    {
        $db = DB::connection($this->getConnection());
        $db->table('portal_menus')
            ->where('portal_id', $db->table('portals')->select('id')->where('code', 'caigou'))
            ->where('code', 'aliexpress_selection_browse')
            ->update(['is_enabled' => $enabled, 'updated_at' => now()]);
    }
};
