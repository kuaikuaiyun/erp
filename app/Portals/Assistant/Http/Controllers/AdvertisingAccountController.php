<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantAdvertisingAccount;
use App\Models\AssistantAdvertisingAgency;
use App\Models\AssistantAdvertisingMedia;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AdvertisingAccountSpreadsheetService;
use App\Portals\Assistant\AdvertisingAccountHistory;
use App\Portals\Assistant\AdvertisingAccountDirectory;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\AssistantAdvertisingScopeService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AdvertisingAccountController extends Controller
{
    private const TIMEZONES = ['-12:00','-11:00','-10:00','-09:00','-08:00','-07:00','-06:00','-05:00','-04:00','-03:00','-02:00','-01:00','+00:00','+01:00','+02:00','+03:00','+04:00','+05:00','+05:30','+06:00','+07:00','+08:00','+09:00','+10:00','+11:00','+12:00','+13:00','+14:00'];

    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantAdvertisingScopeService $scope,
        private readonly AdvertisingAccountSpreadsheetService $spreadsheets,
    ) {}

    public function index(Request $request, AdvertisingAccountHistory $history, AssistantStoreOwnerService $owners): Response|View
    {
        $context = $this->context($request); if ($context instanceof Response) return $context;
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $directory = new AdvertisingAccountDirectory($department->id);
        $similarOnly = $request->boolean('similar');
        $keyword = trim((string) $request->input('keyword', ''));
        $agencyFilter = trim((string) $request->input('agency', ''));
        $mediaFilter = trim((string) $request->input('media', ''));
        $perPage = in_array((int) $request->input('per_page'), [20, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $exceptionsOnly = $request->boolean('exceptions');
        $checkHistory = $exceptionsOnly || $keyword !== '' || $request->boolean('check_history');
        $reviews = $checkHistory
            ? $history->assess($directory->search('', '', '', false)->get(), $owners->visibleAdvertisingDepartmentIds($context['user']))
            : [];
        $query = $directory->search($agencyFilter, $mediaFilter, $keyword, $similarOnly);
        if ($exceptionsOnly) $query->whereIn('id', $this->exceptionIds($reviews));
        $accounts = $query->paginate($perPage)->withQueryString();
        $similarGroups = $directory->similarGroups();
        $similarNumbers = [];
        foreach ($accounts as $account) {
            $group = $similarGroups->get(AdvertisingAccountDirectory::key($account->account_number));
            if ($group) {
                $similarNumbers[$account->id] = $group->reject(fn ($number) => $number === $account->account_number)->implode('、');
            }
        }

        $agencies = AssistantAdvertisingAgency::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->with('advertisingMedia')->orderBy('sort')->orderBy('name')->get();
        $mediaOptions = AssistantAdvertisingMedia::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->orderBy('sort')->orderBy('name')->get();
        $editAssistantDepartmentIds = collect([(int) $department->id])->merge($accounts->pluck('assistant_department_id'))->map(fn ($id) => (int) $id)->unique()->values();
        $editAgencies = AssistantAdvertisingAgency::query()->whereIn('assistant_department_id', $editAssistantDepartmentIds)->where('is_enabled', true)->orderBy('sort')->orderBy('name')->get();
        $editMediaOptions = AssistantAdvertisingMedia::query()->whereIn('assistant_department_id', $editAssistantDepartmentIds)->where('is_enabled', true)->orderBy('sort')->orderBy('name')->get();
        $agencyMediaMap = $agencies->groupBy('name')->map(fn ($items) => $items
            ->pluck('advertisingMedia.name')->filter()->unique()->values()->all());
        return view('portals.assistant.advertising-accounts.index', [
            'checkHistory' => $checkHistory, 'reviews' => $reviews, 'exceptionsOnly' => $exceptionsOnly,
            'portal'=>$context['portal']->loadMissing('menus'),'user'=>$context['user'],'accounts'=>$accounts,
            'assistantDepartments'=>$this->scope->departmentsFor($context['user']),'selectedAssistantDepartment'=>$department,
            'agencies'=>$agencies,'mediaOptions'=>$mediaOptions,'agencyMediaMap'=>$agencyMediaMap,
            'editAgencies'=>$editAgencies,'editMediaOptions'=>$editMediaOptions,'timezones'=>self::TIMEZONES,
            'agencyFilter'=>$agencyFilter,'mediaFilter'=>$mediaFilter,
            'keyword' => $keyword, 'similarOnly' => $similarOnly, 'similarNumbers' => $similarNumbers,
            'similarCount' => $similarGroups->count(), 'numberGroups' => $directory->groups,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $context = $this->context($request); if ($context instanceof Response) return redirect()->back();
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $data = $request->validate([
            'advertising_agency_id'=>['required','integer'], 'advertising_media_id'=>['required','integer'],
            'account_name'=>['required','string','max:191'], 'account_number'=>['required','string','max:191'],
            'timezone'=>['nullable',Rule::in(self::TIMEZONES)],
        ], ['advertising_agency_id.required'=>'请选择代理。','advertising_media_id.required'=>'请选择社媒。','account_name.required'=>'请填写账号名称。','account_number.required'=>'请填写账号编号。']);
        $agency = AssistantAdvertisingAgency::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->with('advertisingMedia')->findOrFail($data['advertising_agency_id']);
        $media = AssistantAdvertisingMedia::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->findOrFail($data['advertising_media_id']);
        $agency = $this->agencyForMedia($agency, $media);
        $this->saveAccount((int) $department->id, $agency, $media, $data);
        return redirect()->route('assistant.advertising-accounts.index', ['assistant_department_id'=>$department->id])->with('success', '广告账号已保存。');
    }

    public function update(Request $request, AssistantAdvertisingAccount $assistantAdvertisingAccount): RedirectResponse
    {
        $context = $this->context($request); if ($context instanceof Response) return redirect()->back();
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        abort_unless((int) $assistantAdvertisingAccount->assistant_department_id === (int) $department->id, 403, '无权修改该助理部门的广告账号。');

        $data = $request->validate([
            'advertising_agency_id'=>['required','integer'], 'advertising_media_id'=>['required','integer'],
            'account_name'=>['required','string','max:191'], 'account_number'=>['required','string','max:191'],
            'timezone'=>['nullable',Rule::in(self::TIMEZONES)],
        ], ['advertising_agency_id.required'=>'请选择代理。','advertising_media_id.required'=>'请选择社媒。','account_name.required'=>'请填写账号名称。','account_number.required'=>'请填写账号编号。']);

        abort_unless($assistantAdvertisingAccount->is_enabled, 404);
        $agency = AssistantAdvertisingAgency::query()->where('assistant_department_id', $assistantAdvertisingAccount->assistant_department_id)->where('is_enabled', true)->findOrFail($data['advertising_agency_id']);
        $media = AssistantAdvertisingMedia::query()->where('assistant_department_id', $assistantAdvertisingAccount->assistant_department_id)->where('is_enabled', true)->findOrFail($data['advertising_media_id']);
        $agency = $this->agencyForMedia($agency, $media);
        $number = trim($data['account_number']);
        try {
            $assistantAdvertisingAccount->update([
                'advertising_agency_id' => $agency->id, 'advertising_media_id' => $media->id,
                'agency' => $agency->name, 'media' => $media->name, 'account_name' => trim($data['account_name']),
                'account_number' => $number, 'timezone' => $data['timezone'] ?? null,
                'operator_user_id' => null, 'operation_department_id' => null,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $duplicate = AssistantAdvertisingAccount::query()->useWritePdo()
                ->where('assistant_department_id', $department->id)
                ->where('is_enabled', true)->where('account_number', $number)
                ->whereKeyNot($assistantAdvertisingAccount->getKey())->first();
            if (! $duplicate) throw $exception;

            return back()->withErrors(['account_number' =>
                "当前助理部门的账号编号「{$number}」已由「{$duplicate->account_name}」（代理：{$duplicate->agency}）使用。",
            ])->withInput();
        }

        return redirect()->route('assistant.advertising-accounts.index', ['assistant_department_id'=>$department->id])->with('success', '广告账号已更新。');
    }

    public function destroy(Request $request, AssistantAdvertisingAccount $assistantAdvertisingAccount): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return redirect()->back();
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        abort_unless($assistantAdvertisingAccount->assistant_department_id === (int) $department->id, 403);
        $data = $request->validate(['account_number' => ['required', 'string', 'max:191']]);

        // Keep historical references intact. Adding this exact number again reactivates the row.
        $deleted = AssistantAdvertisingAccount::query()->whereKey($assistantAdvertisingAccount->id)
            ->where('assistant_department_id', $department->id)->where('is_enabled', true)
            ->where('account_number', $data['account_number'])->update(['is_enabled' => false]);
        if (! $deleted) return back()->withErrors(['account_number' => __('advertising.delete_stale')]);

        return back()->with('success', __('advertising.deleted', ['number' => $data['account_number']]));
    }

    public function destroyBatch(Request $request): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return redirect()->back();

        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $data = $request->validate([
            'account_ids' => ['required', 'array', 'min:1'],
            'account_ids.*' => ['integer', 'distinct', 'min:1'],
        ], [
            'account_ids.required' => '请选择要删除的广告账号。',
            'account_ids.min' => '请选择要删除的广告账号。',
            'account_ids.*.distinct' => '广告账号选择重复，请刷新页面后重试。',
        ]);

        $ids = array_map('intval', $data['account_ids']);
        $accounts = AssistantAdvertisingAccount::query()
            ->whereIn('id', $ids)
            ->where('assistant_department_id', $department->id)
            ->where('is_enabled', true)
            ->get();

        abort_unless($accounts->count() === count($ids), 422, '部分广告账号已删除或无权操作，请刷新页面后重试。');

        DB::connection(config('admin.database.connection') ?: config('database.default'))->transaction(function () use ($ids, $department): void {
            AssistantAdvertisingAccount::query()
                ->whereIn('id', $ids)
                ->where('assistant_department_id', $department->id)
                ->where('is_enabled', true)
                ->update(['is_enabled' => false]);
        });

        return back()->with('success', '已删除 '.count($ids).' 个广告账号。');
    }

    public function importTemplate(Request $request): Response
    {
        $context = $this->context($request); if ($context instanceof Response) return $context;
        return $this->spreadsheets->template();
    }

    private function exceptionIds(array $reviews): array
    {
        return array_keys(array_filter($reviews, fn ($review) => $review['reason'] !== null));
    }

    public function export(Request $request, AdvertisingAccountHistory $history, AssistantStoreOwnerService $owners): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $agency = trim((string) $request->input('agency', ''));
        $media = trim((string) $request->input('media', ''));
        $keyword = trim((string) $request->input('keyword', ''));
        $directory = new AdvertisingAccountDirectory($department->id);
        $query = $directory->search($agency, $media, $keyword, $request->boolean('similar'));
        if ($request->boolean('exceptions')) {
            $reviews = $history->assess($directory->search('', '', '', false)->get(), $owners->visibleAdvertisingDepartmentIds($context['user']));
            $query->whereIn('id', $this->exceptionIds($reviews));
        }
        $accounts = $query->get();

        return $this->spreadsheets->export($accounts, (string) $department->name);
    }

    public function import(Request $request): RedirectResponse
    {
        $context = $this->context($request); if ($context instanceof Response) return redirect()->back();
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $request->validate(['import_file'=>['required','file','mimes:xlsx,xls','max:20480']], ['import_file.required'=>'请选择要导入的 Excel 文件。','import_file.mimes'=>'仅支持 XLSX、XLS 格式。']);
        try { $rows = $this->spreadsheets->read($request->file('import_file')); }
        catch (\Throwable $exception) { return back()->withErrors(['import_file'=>'读取失败：'.$exception->getMessage()]); }
        if ($rows === []) return back()->withErrors(['import_file'=>'表格中没有可导入的数据。']);

        $agencies = AssistantAdvertisingAgency::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->with('advertisingMedia')->get();
        $errors = []; $saved = 0;
        DB::connection(config('admin.database.connection') ?: config('database.default'))->transaction(function () use ($rows, $agencies, $department, &$errors, &$saved): void {
            foreach ($rows as $row) {
                $number = trim($row['账号编号'] ?? ''); $name = trim($row['账号名称'] ?? '');
                $agency = $agencies->first(fn ($item) => mb_strtolower(trim($item->name)) === mb_strtolower(trim($row['代理'] ?? '')) && mb_strtolower(trim((string)$item->advertisingMedia?->name)) === mb_strtolower(trim($row['社媒'] ?? '')));
                $timezone = trim($row['时区（可空）'] ?? '');
                if (!$agency || $name === '' || $number === '' || ($timezone !== '' && !in_array($timezone, self::TIMEZONES, true))) {
                    $errors[] = '第'.$row['_row'].'行：'.(!$agency?'代理/社媒未匹配；':'').($name===''?'账号名称为空；':'').($number===''?'账号编号为空；':'').(($timezone!==''&&!in_array($timezone,self::TIMEZONES,true))?'时区格式不正确；':'');
                    continue;
                }
                $this->saveAccount((int)$department->id, $agency, $agency->advertisingMedia, ['account_name'=>$name,'account_number'=>$number,'timezone'=>$timezone ?: null]);
                $saved++;
            }
        });
        $redirect = redirect()->route('assistant.advertising-accounts.index', ['assistant_department_id'=>$department->id])->with('success', "成功导入 {$saved} 个广告账号。");
        return $errors === [] ? $redirect : $redirect->with('import_warnings', array_slice($errors, 0, 20));
    }

    // The form shows one option per agency name, while each medium has its own agency ID and rate.
    private function agencyForMedia(AssistantAdvertisingAgency $agency, AssistantAdvertisingMedia $media): AssistantAdvertisingAgency
    {
        if ($agency->advertising_media_id === (int) $media->id) return $agency;

        $matches = AssistantAdvertisingAgency::query()
            ->where('assistant_department_id', $agency->assistant_department_id)
            ->where('advertising_media_id', $media->id)->where('is_enabled', true)
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($agency->name))])
            ->limit(2)->get();
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages(['advertising_media_id' => __('advertising.invalid')]);
        }

        return $matches->first();
    }

    private function saveAccount(int $assistantDepartmentId, AssistantAdvertisingAgency $agency, AssistantAdvertisingMedia $media, array $data): void
    {
        $identity = [
            'assistant_department_id' => $assistantDepartmentId,
            'account_number' => trim($data['account_number']),
            'is_enabled' => true,
        ];
        $values = [
            'advertising_agency_id' => $agency->id, 'advertising_media_id' => $media->id,
            'agency' => $agency->name, 'media' => $media->name,
            'account_name' => trim($data['account_name']),
            'operator_user_id' => null, 'operation_department_id' => null,
        ];
        // 空时区保留启用账号的现值，新账号不继承停用档案。
        if (!empty($data['timezone'])) $values['timezone'] = $data['timezone'];
        AssistantAdvertisingAccount::query()->updateOrCreate($identity, $values);
    }

    private function context(Request $request): array|Response
    {
        $context=$this->portalEntries->portalContext($request); if($context instanceof Response)return $context;
        $this->authorization->assertAssistantPortal($context['portal']); return $context;
    }
}
