<?php

namespace App\Http\Middleware;

use App\Portal\Services\PortalDomainService;
use App\Portal\Services\PortalMenuAuthorizationService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Ladmin\Auth\Database\OperationLog;
use Ladmin\Facades\Admin;
use Throwable;

class RecordPortalOperation extends RecordAdminOperation
{
    public function handle(Request $request, Closure $next)
    {
        $route = $request->route();
        if (!$route || $request->is('auth/*', trim(config('admin.route.prefix'), '/').'/*')
            || array_intersect(['admin', 'admin.log'], $route->middleware())
            || in_array($request->method(), ['HEAD', 'OPTIONS'], true)
            || ($request->isMethod('GET') && (
                $request->routeIs('*.product-image', '*.image', '*.images.show', '*.screenshot',
                    '*.shopify-remote-image', '*.shopify-image', '*.warehouse-image', '*.physical-image', '*.link-sku-images')
                || $request->is(
                    '*pending-count', '*/badge', '*/unread', 'message-center/feed', 'message-center/recipients', '*/order-sync',
                    '*/heartbeat', '*/poll', '*/edit-status', '*/screenshots/*', '*/images/*', '*/thumbnail'
                )
            ))
            || !$this->shouldLogOperation($request)) {
            return $next($request);
        }

        $actor = Admin::user();
        $started = hrtime(true);
        $response = $failure = null;
        try {
            return $response = $next($request);
        } catch (Throwable $exception) {
            $failure = $exception;
            throw $exception;
        } finally {
            try {
                // Some standalone portal endpoints do not call PortalEntryController.
                $portal = $request->attributes->get('audit.portal') ?? app(PortalDomainService::class)->portalForRequest($request);
                if ($portal) {
                    $menu = $request->attributes->has('audit.menu')
                        ? $request->attributes->get('audit.menu')
                        : app(PortalMenuAuthorizationService::class)->menuForRequest($portal, $request->path(), $request->query());
                    $page = $menu?->title ?: ($menu?->title_key ? __($menu->title_key) : null);
                    $page ??= match (true) {
                        $request->is('/') => '门户首页',
                        $request->is('management/menus*') => '菜单配置',
                        $request->is('message-center*') => '消息中心',
                        default => $route->getName() ?: '业务页面',
                    };
                    $result = $this->result($response, $failure);
                    $view = $response && method_exists($response, 'getOriginalContent') ? $response->getOriginalContent() : null;
                    if ($view instanceof View && $view->name() === 'portal.notice') {
                        $result = '未进入门户 · '.$response->getStatusCode();
                    }

                    // Keep static path segments and numeric record IDs. Never store signed URLs or arbitrary path parameters.
                    $ids = [];
                    $path = preg_replace_callback('/\{([^}?]+)\??\}/', function ($match) use ($route, &$ids) {
                        $key = $match[1];
                        $value = $route->originalParameter($key);
                        if (preg_match('/token|secret|signature|password|code|key|phone|pin|card|hash/i', $key)
                            || !is_scalar($value) || !preg_match('/^\d{1,20}$/D', (string) $value)) {
                            return $match[0];
                        }
                        $label = match ($key) {
                            'report' => '报表编号', 'domainStore', 'store' => '店铺编号',
                            'account' => '账号编号', 'product' => '产品编号', 'submission' => '提报编号',
                            'order' => '订单编号', 'id' => '记录编号', default => '记录编号（'.$key.'）',
                        };
                        return $ids[$label] = (string) $value;
                    }, $route->uri());
                    $data = [
                        '_audit' => 1, 'actor' => $actor->name.' (@'.$actor->username.')',
                        'system' => $portal->name, 'operation' => $page.' · '.$this->action($request),
                        'fields' => $ids + $this->fields($request), 'result' => $result,
                        'ms' => round((hrtime(true) - $started) / 1e6),
                    ];
                    OperationLog::create([
                        'user_id' => $actor->getKey(), 'method' => $request->method(), 'ip' => $request->ip(),
                        'path' => mb_substr('@portal/'.$portal->getKey().'/'.ltrim($path, '/'), 0, 255),
                        'input' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
                    ]);
                }
            } catch (Throwable $error) {
                Log::warning('门户操作日志写入失败', ['type' => $error::class]);
            }
        }
    }

    private function action(Request $request): string
    {
        $action = Str::afterLast((string) $request->route()->getName(), '.');
        return match ($action) {
            'approve' => '提交通过', 'reject' => '提交驳回', 'review' => '提交审核结果',
            'bulk-review' => '批量审核', 'export' => '导出', 'import' => '导入',
            'import-template' => '下载导入模板',
            'publish' => '上架', 'submit' => '提报', 'upload' => '上传', 'download' => '下载',
            'order' => $request->routeIs('portal.menus.order') ? '保存排序' : '订单操作',
            'edit' => '打开编辑页', 'create' => '打开新增页', 'show' => '查看详情',
            'store' => '新增', 'update' => '修改', 'destroy' => '删除',
            default => match ($request->method()) {
                'GET' => $request->except(['_pjax', '_token']) ? '查询' : '访问',
                'PUT', 'PATCH' => '修改', 'DELETE' => '删除', default => '提交',
            },
        };
    }

    private function fields(Request $request): array
    {
        $fields = [];
        foreach (['date_from' => '开始日期', 'date_to' => '结束日期', 'report_date' => '提报日期',
            'operator_id' => '运营编号', 'store_id' => '店铺编号', 'product_id' => '产品编号', 'page' => '页码'] as $key => $label) {
            $value = $request->input($key);
            if (is_scalar($value) && preg_match('/^[0-9-]{1,24}$/D', (string) $value)) {
                $fields[$label] = (string) $value;
            }
        }
        if (in_array($request->input('decision'), ['approved', 'rejected'], true)) {
            $fields['审核选择'] = $request->input('decision') === 'approved' ? '通过' : '驳回';
        }

        return $fields;
    }
}
