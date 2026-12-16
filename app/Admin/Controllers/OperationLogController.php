<?php

namespace App\Admin\Controllers;

use App\Models\Portal;
use App\Support\AdminOperation;
use Ladmin\Auth\Database\OperationLog;
use Ladmin\Controllers\LogController;
use Ladmin\Grid;
use Ladmin\Grid\Exporters\CsvExporter;

class OperationLogController extends LogController
{
    protected function grid(): Grid
    {
        $grid = new Grid(new OperationLog());
        $grid->model()->with('user')->orderByDesc('id');
        $grid->column('id', 'ID')->sortable();
        $grid->column('user_id', '操作人')->display(function () {
            $data = AdminOperation::read($this->input);
            return e($data['actor'] ?? ($this->user?->name ?: '用户 #'.$this->user_id));
        });
        $grid->column('source_system', '来源系统')->display(function () {
            return str_starts_with($this->path, '@portal/')
                ? e(AdminOperation::read($this->input)['system'] ?? '业务门户')
                : '总后台';
        });
        $grid->column('path', '操作内容')->display(function () {
            $data = AdminOperation::read($this->input);
            $title = $data['operation'] ?? AdminOperation::describe($this->method, $this->path, $data['fields']);
            $path = preg_replace('~^@portal/\d+/~', '/', $this->path);
            return '<strong style="color:#215e86">'.e($title).'</strong>'
                .(filled($data['target'] ?? null) ? ' · '.e($data['target']) : '')
                .'<br><small class="text-muted" style="overflow-wrap:anywhere">'.e($path).'</small>';
        });
        $grid->column('input', '操作明细')->display(function () {
            return view('admin.operation-log.details', AdminOperation::read($this->input))->render();
        });
        $grid->column('response_info', '响应 / 耗时')->display(function () {
            $data = AdminOperation::read($this->input);
            return e($data['result']).(isset($data['ms']) ? '<br><small class="text-muted">'.e($data['ms']).' ms</small>' : '');
        });
        $grid->column('method', '请求方式');
        $grid->column('ip', '来源 IP');
        $grid->column('created_at', '操作时间（北京时间）')->display(function () {
            $raw = $this->getRawOriginal('created_at');
            if (!$raw || str_starts_with($raw, '0000-00-00')) {
                return '—';
            }

            return $this->created_at->copy()->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
        });
        $grid->disableCreateButton();
        $grid->actions(function (Grid\Displayers\Actions $actions) {
            $actions->disableEdit();
            $actions->disableView();
        });
        $grid->filter(function (Grid\Filter $filter) {
            $users = config('admin.database.users_model');
            $filter->equal('user_id', '操作人')->select($users::pluck('name', 'id'));
            $systems = ['admin' => '总后台'];
            $portal = new Portal();
            if ($portal->getConnection()->getSchemaBuilder()->hasTable($portal->getTable())) {
                $systems += Portal::query()->orderBy('name')->pluck('name', 'id')->all();
            }
            $filter->where(function ($query) {
                if ($this->input === 'admin') {
                    $query->where('path', 'not like', '@portal/%');
                } else {
                    $query->where('path', 'like', '@portal/'.(int) $this->input.'/%');
                }
            }, '来源系统', 'source_system')->select($systems);
            $failures = ['请求失败', '处理失败', '返回错误', '校验未通过', '请求异常', '未进入门户'];
            $statuses = ['正常响应', '处理成功', ...$failures, '重定向', '已请求导出', '历史未记录', '旧记录无法解析'];
            $options = ['failed' => '全部失败与异常'] + array_combine($statuses, $statuses);
            $filter->where(function ($query) use ($failures, $options) {
                if (!isset($options[$this->input])) {
                    return;
                }
                // 旧日志可能不是有效 JSON。按实际处理结果筛选，HTTP 200 也可能是处理失败。
                $result = "json_extract(input, '$.result')";
                $label = $query->getConnection()->getDriverName() === 'sqlite'
                    ? "substr($result, 1, instr($result || ' · ', ' · ') - 1)"
                    : "substring_index(json_unquote($result), ' · ', 1)";
                $status = "case when json_valid(input) then
                    case when json_extract(input, '$._audit') = 1 and json_extract(input, '$.fields') is not null
                        then coalesce($label, '历史未记录') else '历史未记录' end
                    else '旧记录无法解析' end";
                $selected = $this->input === 'failed' ? $failures : [$this->input];
                $query->whereIn($query->getConnection()->raw($status), $selected);
            }, '操作状态', 'operation_status')->select($options);
            $filter->equal('method', '请求方式')->select(array_combine(OperationLog::$methods, OperationLog::$methods));
            $filter->like('path', '请求路径');
            $filter->equal('ip', '来源 IP');
        });

        $exporter = new CsvExporter();
        foreach (['user_id','source_system','path','input','response_info','method','ip'] as $column) {
            $exporter->column($column, function ($html) {
                $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '</div>', '</summary>'], ' ', $html)), ENT_QUOTES, 'UTF-8'));
                return preg_match('/^[=+@-]/', $text) ? "'".$text : $text;
            });
        }
        $grid->exporter($exporter);

        return $grid;
    }
}
