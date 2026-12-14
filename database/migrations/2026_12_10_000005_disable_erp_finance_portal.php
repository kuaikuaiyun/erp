<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function getConnection()
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        DB::connection($this->getConnection())->table('portals')
            ->where('code', 'caiwu')
            ->whereIn('status', ['enabled', 'maintenance'])
            ->update(['status' => 'disabled', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Re-enabling the portal is an explicit action in Portal Management.
    }
};
