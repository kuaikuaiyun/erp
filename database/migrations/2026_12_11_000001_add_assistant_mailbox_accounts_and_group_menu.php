<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('assistant_mailbox_accounts')) {
            $schema->create('assistant_mailbox_accounts', function (Blueprint $table): void {
                $table->id();
                $table->string('email')->unique();
                $table->string('provider', 20);
                $table->text('credential')->nullable();
                $table->string('remark', 500)->nullable();
                $table->boolean('is_enabled')->default(true)->index();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
        if (! $schema->hasTable('portals') || ! $schema->hasTable('portal_menus')) return;
        $db = DB::connection($connection);
        $portalId = $db->table('portals')->where('code', 'zhuli')->value('id');
        if (! $portalId) return;
        $parent = ['parent_id' => 0, 'title' => '邮箱管理', 'title_key' => '', 'path' => '#', 'icon' => 'fa-envelope', 'sort' => 90, 'is_enabled' => true, 'updated_at' => now()];
        if ($schema->hasColumn('portal_menus', 'permission_slug')) $parent['permission_slug'] = 'portal.zhuli.mailbox_verification_code';
        $db->table('portal_menus')->updateOrInsert(['portal_id' => $portalId, 'code' => 'assistant_mailbox_management'], [...$parent, 'created_at' => now()]);
        $parentId = $db->table('portal_menus')->where(['portal_id' => $portalId, 'code' => 'assistant_mailbox_management'])->value('id');
        foreach ([
            ['code' => 'assistant_mailbox_accounts', 'title' => '账号信息', 'path' => '/assistant/mailbox-accounts', 'icon' => 'fa-address-book-o', 'sort' => 1],
            ['code' => 'assistant_mailbox_verification_code', 'title' => '邮箱验证码接收器', 'path' => '/assistant/mailbox-verification-code', 'icon' => 'fa-envelope-open-o', 'sort' => 2],
        ] as $item) {
            $values = ['parent_id' => $parentId, 'title' => $item['title'], 'title_key' => '', 'path' => $item['path'], 'icon' => $item['icon'], 'sort' => $item['sort'], 'is_enabled' => true, 'updated_at' => now()];
            if ($schema->hasColumn('portal_menus', 'permission_slug')) $values['permission_slug'] = 'portal.zhuli.mailbox_verification_code';
            $db->table('portal_menus')->updateOrInsert(['portal_id' => $portalId, 'code' => $item['code']], [...$values, 'created_at' => now()]);
        }
        $permissions = config('admin.database.permissions_table');
        if ($schema->hasTable($permissions)) {
            $db->table($permissions)->where('slug', 'portal.zhuli.mailbox_verification_code')->update([
                'name' => '[助理系统] 邮箱管理', 'http_method' => 'GET,POST,PUT,PATCH',
                'http_path' => "/assistant/mailbox-accounts\r\n/assistant/mailbox-accounts/*\r\n/assistant/mailbox-verification-code", 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);
        if ($schema->hasTable('portal_menus')) {
            $db->table('portal_menus')->whereIn('code', ['assistant_mailbox_accounts', 'assistant_mailbox_management'])->delete();
            $db->table('portal_menus')->where('code', 'assistant_mailbox_verification_code')->update(['parent_id' => 0, 'title' => '邮箱验证码接收器', 'updated_at' => now()]);
        }
        $schema->dropIfExists('assistant_mailbox_accounts');
    }
};
