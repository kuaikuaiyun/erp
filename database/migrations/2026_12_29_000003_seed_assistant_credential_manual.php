<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TITLE = '店铺密钥填写教程';

    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('assistant_operation_manuals')) {
            return;
        }

        $db = DB::connection($connection);
        $now = now();
        $html = <<<'HTML'
<article class="credential-manual">
<style>
.credential-manual{max-width:1180px;margin:0 auto;padding:34px 42px 70px;background:#f7fafc;color:#36556b;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",sans-serif;line-height:1.75}
.credential-manual h1{margin:0 0 10px;color:#173f60;font-size:30px}.credential-manual .intro{margin:0 0 28px;color:#6b8495}
.credential-manual h2{margin:34px 0 14px;padding:12px 16px;border-left:4px solid #2c91bf;background:#eaf5fa;color:#214f6b;font-size:21px}
.credential-manual h3{margin:22px 0 8px;color:#285e7d;font-size:17px}.credential-manual p{margin:8px 0}.credential-manual ol{padding-left:25px}.credential-manual li{margin:6px 0}
.credential-manual .images{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:14px 0 20px}.credential-manual .images.single{grid-template-columns:minmax(0,1fr)}
.credential-manual figure{margin:0;padding:8px;border:1px solid #d5e4ec;border-radius:8px;background:#fff;box-shadow:0 2px 8px rgba(30,70,95,.08)}
.credential-manual figure img{display:block;width:100%;height:auto}.credential-manual figcaption{padding:6px 4px 1px;color:#6d8798;font-size:12px;text-align:center}
.credential-manual .note{margin:16px 0;padding:13px 16px;border-radius:7px;background:#fff7df;color:#765917}.credential-manual code{padding:2px 6px;border-radius:4px;background:#eef4f8;color:#245673}
@media(max-width:760px){.credential-manual{padding:22px 16px 45px}.credential-manual .images{grid-template-columns:1fr}.credential-manual h1{font-size:24px}}
</style>
<h1>店铺密钥填写教程</h1>
<p class="intro">用于配置 Shopline、XShoppy、Shopyy / NBC 店铺的后台 API 凭据。请先确认当前操作的店铺，再把对应平台的密钥填写到店铺列表中。</p>

<h2>一、Shopline</h2>
<h3>步骤 1：创建开发应用</h3>
<p>登录 Shopline 后台，进入左侧菜单<strong>应用 → 开发应用</strong>，点击<strong>创建应用</strong>。应用名称可以自定义，开发者选择自己，邮箱会自动填写。</p>
<div class="images">
<figure><img src="/assets/erp/credential-guide/shopline-01-open-development-apps.png" alt="Shopline 进入开发应用"><figcaption>进入开发应用</figcaption></figure>
<figure><img src="/assets/erp/credential-guide/shopline-02-create-app.png" alt="Shopline 创建应用"><figcaption>创建应用</figcaption></figure>
</div>
<h3>步骤 2：配置集成后台 API 权限</h3>
<p>进入刚创建的开发应用，在<strong>权限配置</strong>中找到<strong>集成后台 API</strong>，点击右侧<strong>配置</strong>，勾选<strong>全选</strong>后点击右上角<strong>保存</strong>。</p>
<div class="images">
<figure><img src="/assets/erp/credential-guide/shopline-03-open-api-config.png" alt="Shopline 配置后台 API"><figcaption>打开集成后台 API 配置</figcaption></figure>
<figure><img src="/assets/erp/credential-guide/shopline-04-select-permissions.png" alt="Shopline 全选权限并保存"><figcaption>全选权限并保存</figcaption></figure>
</div>
<h3>步骤 3：复制当前店铺的访问令牌</h3>
<p>进入开发应用的<strong>API 凭据</strong>，在<strong>后台 API 访问令牌</strong>区域点击<strong>复制</strong>，将令牌填写到系统对应店铺的 Shopline Access Token 后保存。</p>
<div class="images single"><figure><img src="/assets/erp/credential-guide/shopline-05-copy-token.png" alt="Shopline 复制后台 API 访问令牌"><figcaption>复制后台 API 访问令牌</figcaption></figure></div>
<h3>步骤 4：配置 IP 白名单</h3>
<p>点击进入<strong>应用设置</strong>，在<strong>安全设置 → IP 白名单</strong>中填写服务器 IP 地址 <code>45.82.72.51</code>，然后保存。Shopline 新版接口需要配置白名单，否则 API 请求可能被禁止访问。</p>
<div class="images single"><figure><img src="/assets/erp/credential-guide/shopline-06-ip-whitelist.png" alt="Shopline 配置 IP 白名单"><figcaption>配置 IP 白名单</figcaption></figure></div>

<h2>二、XShoppy</h2>
<h3>步骤 1：进入设置</h3>
<p>登录 XShoppy 后台，在左侧菜单点击<strong>设置</strong>，进入<strong>基础信息</strong>。</p>
<div class="images single"><figure><img src="/assets/erp/credential-guide/xshoppy-01-settings.png" alt="XShoppy 设置与基础信息"><figcaption>进入设置与基础信息</figcaption></figure></div>
<h3>步骤 2：找到 API 接口并填写凭据</h3>
<p>在基础信息页面向下滚动至底部，找到<strong>API 接口</strong>，复制<strong>API 密钥</strong>和<strong>密码</strong>，填写到系统对应店铺后保存。共享密钥无需填写。</p>
<div class="images single"><figure><img src="/assets/erp/credential-guide/xshoppy-02-api-credentials.png" alt="XShoppy API 接口凭据"><figcaption>复制 API 密钥和密码</figcaption></figure></div>

<h2>三、Shopyy / NBC</h2>
<h3>步骤 1：进入开发者页面</h3>
<p>登录店铺后台，依次进入<strong>店铺设置 → 系统设置 → 开发者</strong>。</p>
<div class="images single"><figure><img src="/assets/erp/credential-guide/shopyy-nbc-01-developer.png" alt="Shopyy / NBC 进入开发者页面"><figcaption>进入开发者页面</figcaption></figure></div>
<h3>步骤 2：配置 IP 白名单</h3>
<p>点击<strong>IP 白名单</strong>，填写服务器 IP 地址 <code>45.82.72.51</code>，点击<strong>确定</strong>保存。</p>
<div class="images single"><figure><img src="/assets/erp/credential-guide/shopyy-nbc-02-whitelist.png" alt="Shopyy / NBC 配置 IP 白名单"><figcaption>配置 IP 白名单</figcaption></figure></div>
<h3>步骤 3：复制 Token 并保存到 ERP</h3>
<p>复制对应开发者应用的 Token，粘贴到 ERP 对应店铺的 Token 栏并保存。通常等待约 10 分钟后，系统开始同步店铺订单，具体同步范围以现有订单同步规则为准。</p>
<div class="images single"><figure><img src="/assets/erp/credential-guide/shopyy-nbc-03-token.png" alt="Shopyy / NBC 复制开发者应用 Token"><figcaption>复制开发者应用 Token</figcaption></figure></div>

<div class="note"><strong>安全提醒</strong>　访问令牌、API 密钥和密码属于敏感信息。请勿发送到群聊或公开文档，配置前确认店铺对应关系，保存成功后按系统提示管理凭据。</div>
</article>
HTML;

        $existing = $db->table('assistant_operation_manuals')
            ->where('portal_code', 'zhuli')
            ->where('title', self::TITLE)
            ->first(['id']);

        $values = [
            'portal_code' => 'zhuli',
            'category' => null,
            'sort_order' => 1,
            'title' => self::TITLE,
            'html_content' => $html,
            'original_filename' => 'store-credential-guide.html',
            'uploaded_by' => null,
            'uploaded_by_name' => '系统',
            'updated_at' => $now,
        ];
        if ($existing) {
            $db->table('assistant_operation_manuals')->where('id', $existing->id)->update($values);
        } else {
            $db->table('assistant_operation_manuals')->insert([...$values, 'created_at' => $now]);
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        if (! Schema::connection($connection)->hasTable('assistant_operation_manuals')) {
            return;
        }

        DB::connection($connection)->table('assistant_operation_manuals')
            ->where('portal_code', 'zhuli')
            ->where('title', self::TITLE)
            ->delete();
    }
};
