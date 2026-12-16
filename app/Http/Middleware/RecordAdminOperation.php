<?php

namespace App\Http\Middleware;

use App\Models\AdminUser;
use App\Models\Department;
use App\Services\DepartmentOrganizationService;
use App\Support\AdminOperation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Ladmin\Auth\Database\OperationLog;
use Ladmin\Facades\Admin;
use Ladmin\Middleware\LogOperation;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordAdminOperation extends LogOperation
{
    public function handle(Request $request, Closure $next)
    {
        if (!$this->shouldLogOperation($request)) {
            return $next($request);
        }

        $started = hrtime(true);
        $actor = Admin::user();
        $log = [
            'user_id' => $actor->getKey(), 'method' => $request->method(),
            'path' => mb_substr($request->path(), 0, 255), 'ip' => $request->ip(),
        ];
        $data = [
            '_audit' => 1, 'actor' => $actor->name.' (@'.$actor->username.')',
            'fields' => AdminOperation::fields($request->input()),
        ];
        $before = $this->snapshot($request);
        // The native grid CSV exporter exits after sending the stream, bypassing finally.
        $pending = null;
        if ($request->isMethod('GET') && isset($data['fields']['导出'])) {
            try {
                $pending = OperationLog::create($log + ['input' => json_encode($data + ['result' => '已请求导出'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
            } catch (Throwable $error) {
                Log::warning('导出日志写入失败', ['type' => $error::class]);
            }
        }
        $response = null;
        $failure = null;
        try {
            return $response = $next($request);
        } catch (Throwable $error) {
            $failure = $error;
            throw $error;
        } finally {
            try {
                $data['ms'] = round((hrtime(true) - $started) / 1e6);
                $data['result'] = $this->result($response, $failure);
                if ($before !== null) {
                    $data['target'] = $before['name'];
                    if (!$request->isMethodSafe() && !$failure && ($after = $this->snapshot($request)) !== null) {
                        $changes = [];
                        $default = str_starts_with(AdminOperation::path($request->path()), 'organization/accounts/') ? '跟随部门' : '未直接授权';
                        foreach ($before['values'] + $after['values'] as $label => $_) {
                            $old = $before['values'][$label] ?? $default;
                            $new = $after['values'][$label] ?? $default;
                            if ($old !== $new) {
                                $changes[$label] = $old.' → '.$new;
                            }
                        }
                        $data['changes'] = array_slice($changes, 0, 80, true);
                        if (count($changes) > 80) {
                            $data['changes']['更多变更'] = '另有 '.(count($changes) - 80).' 项';
                        }
                    }
                }
                $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
                if (strlen($json) > 60000) {
                    $data['changes'] = ['提示' => '变更明细过长，已省略'];
                    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
                }
                if ($pending) {
                    $pending->update(['input' => $json]);
                } else {
                    OperationLog::create($log + ['input' => $json]);
                }
            } catch (Throwable $error) {
                Log::warning('后台操作日志写入失败', ['type' => $error::class]);
            }
        }
    }

    protected function result(?Response $response, ?Throwable $failure): string
    {
        if ($failure instanceof ValidationException || ($response && $response->getStatusCode() === 422)) {
            return '校验未通过';
        }
        if (!$response) {
            return '请求异常';
        }
        $status = $response->getStatusCode();
        if ($response->isRedirection()) {
            // Only consider flash data created by this request, not the previous page.
            $flashed = session()->get('_flash.new', []);
            if (array_intersect(['errors', 'error'], $flashed)) {
                return '返回错误 · '.$status;
            }
            if (in_array('success', $flashed, true)) {
                return '处理成功 · '.$status;
            }
        }
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $body = $response->getData(true);
            if (($body['status'] ?? null) === false || ($body['success'] ?? null) === false) {
                return '处理失败 · '.$status;
            }
        }

        return match (true) {
            $status >= 400 => '请求失败',
            $status >= 300 => '重定向',
            default => '正常响应',
        }.' · '.$status;
    }

    private function snapshot(Request $request): ?array
    {
        $path = AdminOperation::path($request->path());
        if (!preg_match('~^organization/(departments|accounts)/(\d+)(?:/(edit|permissions|members|dissolution))?$~', $path, $match)) {
            return null;
        }

        try {
            $department = $match[1] === 'departments';
            $keys = $department ? ['name', 'short_name', 'sort'] : ['name', 'username', 'status', 'employment_status', 'company_id'];
            $model = ($department ? Department::class : AdminUser::class)::query()->find($match[2]);
            if (!$model) {
                return null;
            }
            $values = [];
            foreach ($keys as $key) {
                $values[AdminOperation::FIELDS[$key]] = AdminOperation::value($key, $model->getRawOriginal($key));
            }
            if (($match[3] ?? '') === 'permissions' && $request->isMethod('PUT')) {
                $organization = app(DepartmentOrganizationService::class);
                $permissions = $department ? $organization->assignedPagePermissions($model) : $organization->assignedUserPageOverrides($model);
                $names = $model->getConnection()->table(config('admin.database.permissions_table'))
                    ->whereIn('id', $permissions->keys())->pluck('name', 'id');
                foreach ($permissions as $id => $permission) {
                    $values['页面 #'.$id.' '.$names->get($id)] = $department
                        ? ($permission->scope === 'descendants' ? '本部门及下级' : '仅本部门')
                        : ($permission->effect === 'allow' ? '允许' : '拒绝');
                }
            }

            return ['name' => $model->name, 'values' => $values];
        } catch (Throwable $error) {
            Log::warning('操作日志读取变更信息失败', ['type' => $error::class]);

            return null;
        }
    }
}
