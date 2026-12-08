<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PORTAL_CODE = 'unsubscribed-payment';

    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $database = DB::connection($this->getConnection());

        $database->transaction(function () use ($database): void {
            $portals = $database->table('portals');
            if ((clone $portals)->where('code', self::PORTAL_CODE)->exists()) {
                return;
            }

            $now = now();
            $portalId = $portals->insertGetId([
                'code' => self::PORTAL_CODE,
                'name' => '未订阅支付中台系统',
                'status' => 'enabled',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $paymentPortalId = $portals->where('code', 'ppay')->value('id');
            $memberships = $database->table('portal_home_folder_portals');
            $folderId = (clone $memberships)->where('portal_id', $paymentPortalId)->value('folder_id');
            if ($folderId !== null) {
                $memberships->insert([
                    'folder_id' => $folderId,
                    'portal_id' => $portalId,
                    'sort' => $database->table('portal_home_folder_portals')->where('folder_id', $folderId)->max('sort') + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Preserve the portal and any configuration added after installation.
    }
};
