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
        $database = DB::connection($connection);
        $portalId = $database->table('portals')->where('code', 'zhuli')->value('id');
        if (! $portalId) return;

        $parent = ['parent_id' => 0, 'title' => '邮箱管理', 'title_key' => '', 'path' => '#', 'icon' => 'fa-envelope', 'sort' => 90, 'is_enabled' => true, 'updated_at' => now()];
        if ($schema->hasColumn('portal_menus', 'permission_slug')) $parent['permission_slug'] = 'portal.zhuli.mailbox_verification_code';
        $database->table('portal_menus')->updateOrInsert(['portal_id' => $portalId, 'code' => 'assistant_mailbox_management'], [...$parent, 'created_at' => now()]);
        $parentId = $database->table('portal_menus')->where(['portal_id' => $portalId, 'code' => 'assistant_mailbox_management'])->value('id');
        foreach ([
            ['code' => 'assistant_mailbox_accounts', 'title' => '账号信息', 'path' => '/assistant/mailbox-accounts', 'icon' => 'fa-address-book-o', 'sort' => 1],
            ['code' => 'assistant_mailbox_verification_code', 'title' => '邮箱验证码接收器', 'path' => '/assistant/mailbox-verification-code', 'icon' => 'fa-envelope-open-o', 'sort' => 2],
        ] as $child) {
            $values = ['parent_id' => $parentId, 'title' => $child['title'], 'title_key' => '', 'path' => $child['path'], 'icon' => $child['icon'], 'sort' => $child['sort'], 'is_enabled' => true, 'updated_at' => now()];
            if ($schema->hasColumn('portal_menus', 'permission_slug')) $values['permission_slug'] = 'portal.zhuli.mailbox_verification_code';
            $database->table('portal_menus')->updateOrInsert(['portal_id' => $portalId, 'code' => $child['code']], [...$values, 'created_at' => now()]);
        }

        $permissions = config('admin.database.permissions_table');
        $roles = config('admin.database.roles_table');
        $pivot = config('admin.database.role_permissions_table');
        if (! $schema->hasTable($permissions) || ! $schema->hasTable($roles) || ! $schema->hasTable($pivot)) return;
        $permissionValues = ['name' => '[助理系统] 邮箱管理', 'http_method' => 'GET,POST,PUT,PATCH', 'http_path' => "/assistant/mailbox-accounts\r\n/assistant/mailbox-accounts/*\r\n/assistant/mailbox-verification-code", 'updated_at' => now()];
        $database->table($permissions)->updateOrInsert(['slug' => 'portal.zhuli.mailbox_verification_code'], [...$permissionValues, 'created_at' => now()]);
        $permissionId = $database->table($permissions)->where('slug', 'portal.zhuli.mailbox_verification_code')->value('id');
        $roleIds = $database->table($pivot.' as rp')->join($permissions.' as p', 'p.id', '=', 'rp.permission_id')->where('p.slug', 'like', 'portal.zhuli.%')->pluck('rp.role_id')->unique();
        foreach ($roleIds as $roleId) $database->table($pivot)->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $database = DB::connection($connection);
        if ($schema->hasTable('portal_menus')) $database->table('portal_menus')->whereIn('code', ['assistant_mailbox_accounts', 'assistant_mailbox_verification_code', 'assistant_mailbox_management'])->delete();
        $permissions = config('admin.database.permissions_table');
        $pivot = config('admin.database.role_permissions_table');
        if ($schema->hasTable($permissions)) {
            $permissionId = $database->table($permissions)->where('slug', 'portal.zhuli.mailbox_verification_code')->value('id');
            if ($permissionId && $schema->hasTable($pivot)) $database->table($pivot)->where('permission_id', $permissionId)->delete();
            $database->table($permissions)->where('slug', 'portal.zhuli.mailbox_verification_code')->delete();
        }
        $schema->dropIfExists('assistant_mailbox_accounts');
    }
};
