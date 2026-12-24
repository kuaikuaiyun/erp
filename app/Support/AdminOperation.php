<?php

namespace App\Support;

use Illuminate\Support\Str;

final class AdminOperation
{
    private const MODULES = [
        'organization/accounts' => '账号管理',
        'organization/departments' => '部门管理',
        'auth/menu' => '菜单管理',
        'auth/login' => '登录页',
        'auth/logout' => '退出登录',
        'auth/setting' => '个人设置',
        'auth/dingtalk/start' => '钉钉扫码登录',
        'portal/portals' => '门户管理',
        'portal/home-folders' => '门户分组',
        'configuration/enterprise-login' => '企业登录配置',
        'configuration/dingtalk' => '钉钉配置',
        'configuration/captcha' => '验证码配置',
        'configuration/watermark' => '水印配置',
        'configuration/basic' => '基础配置',
        'configuration/revenue-percentages' => 'ROI及店铺手续费',
        'configuration/frontend-list-template' => '前端列表模板',
        'configuration/payment-collection' => '收款配置',
    ];

    public const FIELDS = [
        'name' => '名称', 'username' => '登录账号', 'short_name' => '部门简称', 'slug' => '编号',
        'sort' => '排序', 'parent_id' => '上级编号', 'status' => '启用状态', 'employment_status' => '在职状态',
        'company_id' => '公司编号', 'department_id' => '部门编号', 'account_id' => '账号编号',
        'user_id' => '用户编号', 'title' => '标题', 'keyword' => '关键词', 'search' => '搜索',
        'page' => '页码', 'per_page' => '每页条数', 'id' => '记录编号',
    ];

    public static function path(string $path): string
    {
        $path = trim($path, '/');
        foreach ([config('admin.route.prefix'), 'kky', 'admin'] as $prefix) {
            if ($prefix && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
                return ltrim(substr($path, strlen($prefix)), '/');
            }
        }

        return $path;
    }

    public static function describe(string $method, string $path, array $fields): string
    {
        $path = self::path($path);
        if ($path === '') {
            return '访问后台首页';
        }
        $module = '后台';
        $tail = $path;
        foreach (self::MODULES as $prefix => $label) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                $module = $label;
                $tail = trim(substr($path, strlen($prefix)), '/');
                break;
            }
        }
        if ($path === 'auth/logout') {
            return '请求退出登录';
        }
        $read = in_array($method, ['GET','HEAD'], true);
        $id = '';
        if (preg_match('~^(\d+(?:,\d+)*)(?:/(.*))?$~', $tail, $match)) {
            $id = ' #'.$match[1];
            $tail = $match[2] ?? '';
        }
        $action = match ($tail) {
            'permissions' => $read ? '查看页面授权' : '提交页面授权',
            'members' => $read ? '查看部门成员' : '添加部门成员',
            'bindings' => $read ? '查看部门绑定' : '提交部门绑定',
            'dissolution' => $read ? '查看解散方案' : '请求解散部门',
            'create' => '打开新增表单', 'edit' => '打开编辑表单',
            'transfer/export' => '导出账号', 'transfer/template' => '下载导入模板',
            'transfer/preview' => '预览导入', 'status' => '切换状态',
            'authorization-history' => '查看授权历史',
            'company-assignment' => $read ? '查看公司分配' : '提交公司分配',
            default => match ($method) {
                'GET', 'HEAD' => isset($fields['导出']) ? '导出' : ($fields ? '查询' : '访问'),
                'POST' => !$tail && in_array($path, ['organization/accounts','organization/departments','auth/menu','portal/portals','portal/home-folders'], true) ? '请求新增' : '提交',
                'PUT', 'PATCH' => '请求修改', 'DELETE' => '请求删除', default => $method,
            },
        };

        return $module.$id.' · '.$action;
    }

    // Only collect known business fields. Never print arbitrary historical request bodies.
    public static function fields(array $input): array
    {
        $fields = [];
        foreach ($input as $key => $value) {
            $key = preg_replace('/^organization-(accounts|departments)_/', '', (string) $key);
            if ($key === '_export_') {
                $fields['导出'] = '是';
            } elseif (isset(self::FIELDS[$key]) && is_scalar($value) && trim((string) $value) !== '') {
                $fields[self::FIELDS[$key]] = self::value($key, $value);
            }
        }
        if (is_array($input['permissions'] ?? null)) {
            $fields['提交授权设置数'] = count(array_filter($input['permissions'], fn ($p) =>
                is_array($p) ? !empty($p['enabled']) : in_array($p, ['allow', 'deny'], true)
            ));
        }
        if (is_array($input['user_ids'] ?? null)) {
            $ids = array_filter($input['user_ids'], fn ($id) => is_scalar($id) && ctype_digit((string) $id));
            $fields['成员编号'] = implode('、', array_slice($ids, 0, 100));
        }

        return $fields;
    }

    public static function value(string $key, mixed $value): string
    {
        if ($key === 'employment_status') {
            return ['employed' => '在职', 'resigned' => '离职'][$value] ?? '未设置';
        }
        if ($key === 'status' && in_array((string) $value, ['0', '1'], true)) {
            return $value ? '启用' : '停用';
        }

        return filled($value) ? Str::limit((string) $value, 160) : '未设置';
    }

    public static function read(?string $input): array
    {
        $data = json_decode((string) $input, true);
        if (!is_array($data)) {
            return ['fields' => [], 'result' => '旧记录无法解析'];
        }
        if (($data['_audit'] ?? null) === 1 && is_string($data['result'] ?? null) && is_array($data['fields'] ?? null)) {
            $data['fields'] = array_filter($data['fields'], 'is_scalar');
            $data['changes'] = array_filter((array) ($data['changes'] ?? []), 'is_scalar');
            return array_intersect_key(array_filter($data, 'is_scalar'), array_flip(['actor', 'target', 'ms', 'result', 'system', 'operation']))
                + ['fields' => $data['fields'], 'changes' => $data['changes']];
        }

        return ['fields' => self::fields($data), 'result' => '历史未记录'];
    }
}
