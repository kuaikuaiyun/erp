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
        $this->renamePortal('unsubscribed-payment', 'uppay');
    }

    public function down(): void
    {
        $this->renamePortal('uppay', 'unsubscribed-payment');
    }

    private function renamePortal(string $currentCode, string $newCode): void
    {
        DB::connection($this->getConnection())->table('portals')
            ->where('code', $currentCode)
            ->update(['code' => $newCode, 'updated_at' => now()]);
    }
};
