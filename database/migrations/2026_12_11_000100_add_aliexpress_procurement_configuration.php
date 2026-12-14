<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const GROUP = 'aliexpress_procurement_group';

    private const CONFIGURATION = 'aliexpress_procurement_configuration';

    private const PAGES = ['aliexpress_selection_manage', 'aliexpress_selection_browse', 'aliexpress_procurement'];

    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        if (!$schema->hasTable('aliexpress_procurement_apps')) {
            $schema->create('aliexpress_procurement_apps', function (Blueprint $table): void {
                $table->unsignedTinyInteger('id')->primary();
                $table->string('app_key', 191);
                $table->text('app_secret');
                $table->timestamps();
            });
        }
        if (!$schema->hasTable('aliexpress_procurement_accounts')) {
            $schema->create('aliexpress_procurement_accounts', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 191);
                $table->string('buyer_identifier', 191)->unique();
                $table->text('access_token');
                $table->text('refresh_token')->nullable();
                $table->dateTime('access_token_expires_at')->nullable();
                $table->dateTime('refresh_token_expires_at')->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();
            });
        }

        $db = DB::connection($this->getConnection());
        $portalId = $db->table('portals')->where('code', 'caigou')->value('id');
        if (!$portalId) {
            return;
        }

        $db->transaction(function () use ($db, $portalId): void {
            $menus = $db->table('portal_menus')->where('portal_id', $portalId);
            $groupId = (clone $menus)->where('code', self::GROUP)->value('id');
            $groupId ??= $db->table('portal_menus')->insertGetId([
                'portal_id' => $portalId, 'parent_id' => 0, 'code' => self::GROUP,
                'title_key' => 'aliexpress.menus.'.self::GROUP, 'path' => '#',
                'icon' => 'fa-shopping-cart', 'sort' => 60, 'is_enabled' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            (clone $menus)->whereIn('code', self::PAGES)
                ->update(['parent_id' => $groupId, 'title' => null, 'updated_at' => now()]);
            if (!(clone $menus)->where('code', self::CONFIGURATION)->exists()) {
                $db->table('portal_menus')->insert([
                    'portal_id' => $portalId, 'parent_id' => $groupId, 'code' => self::CONFIGURATION,
                    'title_key' => 'aliexpress.menus.'.self::CONFIGURATION, 'path' => '/aliexpress/configuration',
                    'icon' => 'fa-cog', 'sort' => 63, 'is_enabled' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $portalId = $db->table('portals')->where('code', 'caigou')->value('id');
        if (!$portalId) {
            return;
        }

        $db->transaction(function () use ($db, $portalId): void {
            $menus = $db->table('portal_menus')->where('portal_id', $portalId);
            $groupId = (clone $menus)->where('code', self::GROUP)->value('id');
            if (!$groupId) {
                return;
            }
            foreach (self::PAGES as $code) {
                (clone $menus)->where('parent_id', $groupId)->where('code', $code)->update([
                    'parent_id' => 0, 'title' => __('aliexpress.legacy_menus.'.$code, [], 'zh-CN'),
                    'updated_at' => now(),
                ]);
            }
            (clone $menus)->where('code', self::CONFIGURATION)->delete();
            if (!(clone $menus)->where('parent_id', $groupId)->exists()) {
                $menus->where('id', $groupId)->delete();
            }
        });

        // Preserve saved procurement configuration when rolling back the menu changes.
    }
};
