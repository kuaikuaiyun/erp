<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantMailboxAccount;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantAdvertisingScopeService;
use App\Portals\Assistant\MailboxAccountSpreadsheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MailboxAccountController extends Controller
{
    public function __construct(private readonly PortalEntryController $portalEntries, private readonly AssistantPortalAuthorizationService $authorization, private readonly AssistantAdvertisingScopeService $scope, private readonly MailboxAccountSpreadsheetService $spreadsheets) {}

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $keyword = trim((string) $request->input('keyword'));
        $perPage = in_array((int) $request->input('per_page'), [20, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $accounts = AssistantMailboxAccount::query()
            ->select('*')->selectRaw("login_password IS NOT NULL AND login_password <> '' AS login_password_configured")
            ->selectRaw("credential IS NOT NULL AND credential <> '' AS credential_configured")
            ->where('assistant_department_id', $department->id)
            ->when($keyword !== '', fn ($query) => $query->where('email', 'like', '%'.$keyword.'%'))
            ->orderBy('provider')->orderBy('email')->paginate($perPage)->withQueryString();

        return view('portals.assistant.mailbox-accounts.index', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'],
            'accounts' => $accounts, 'keyword' => $keyword, 'assistantDepartments' => $this->scope->departmentsFor($context['user']), 'selectedAssistantDepartment' => $department,
            'canManage' => $this->authorization->canManage($context['user']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $context = $this->context($request);
        abort_if($context instanceof Response, 403);
        $this->authorization->ensureCanManage($context['user']);
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $data = $this->validated($request, null, (int) $department->id);
        AssistantMailboxAccount::query()->create([
            ...$data,
            'login_password' => $this->normalizePassword((string) $data['login_password']),
            'assistant_department_id' => $department->id,
            'credential' => in_array($data['provider'], ['gmail', '163'], true) ? $this->normalizeCredential((string) $data['credential']) : null,
            'is_enabled' => true, 'created_by' => $context['user']->getKey(), 'updated_by' => $context['user']->getKey(),
        ]);
        return back()->with('success', '邮箱账号已添加。');
    }

    public function importTemplate(Request $request): Response|StreamedResponse
    {
        $context = $this->context($request); if ($context instanceof Response) return $context;
        $this->authorization->ensureCanManage($context['user']);
        return $this->spreadsheets->template();
    }

    public function export(Request $request): Response|StreamedResponse
    {
        $context = $this->context($request); if ($context instanceof Response) return $context;
        $this->authorization->ensureCanManage($context['user']);
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $accounts = AssistantMailboxAccount::query()
            ->where('assistant_department_id', $department->id)
            ->orderBy('provider')->orderBy('email')->get();
        return $this->spreadsheets->export($accounts, (string) $department->name);
    }

    public function import(Request $request): RedirectResponse
    {
        $context = $this->context($request); abort_if($context instanceof Response, 403);
        $this->authorization->ensureCanManage($context['user']);
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $request->validate(['import_file' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480']]);
        try { $rows = $this->spreadsheets->read($request->file('import_file')); }
        catch (\Throwable $exception) { return back()->withErrors(['import_file' => $exception->getMessage()]); }
        $saved = 0; $errors = [];
        foreach ($rows as $row) {
            $email = strtolower(trim((string) ($row['邮箱账号'] ?? '')));
            $providerText = strtolower(trim((string) ($row['邮箱类型'] ?? '')));
            $provider = str_contains($providerText, '163') ? '163' : (str_contains($providerText, 'gmail') ? 'gmail' : (str_contains($providerText, 'outlook') || str_contains($providerText, 'hotmail') || str_contains($providerText, 'live') ? 'outlook' : null));
            $loginPassword = trim((string) ($row['邮箱登录密码'] ?? ''));
            $credential = preg_replace('/\s+/', '', trim((string) ($row['客户端授权码'] ?? ''))) ?? '';
            $validDomain = match ($provider) {'gmail'=>(bool)preg_match('/@(gmail|googlemail)\.com$/i',$email),'163'=>(bool)preg_match('/@163\.com$/i',$email),'outlook'=>(bool)preg_match('/@(outlook|hotmail|live)\.com$/i',$email),default=>false};
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $provider || ! $validDomain) { $errors[] = '第 '.$row['_row'].' 行邮箱或类型不正确'; continue; }
            $account = AssistantMailboxAccount::query()
                ->where('assistant_department_id', $department->id)
                ->where('email', $email)
                ->first();
            if (! $account && ($loginPassword === '' || (in_array($provider, ['gmail','163'], true) && $credential === ''))) { $errors[] = '第 '.$row['_row'].' 行缺少登录密码或授权码'; continue; }
            if (in_array($provider, ['gmail','163'], true) && $credential !== '' && $credential !== '已加密保存' && mb_strlen($credential) < 8) { $errors[] = '第 '.$row['_row'].' 行客户端授权码长度不正确'; continue; }
            $values = ['provider'=>$provider,'remark'=>trim((string)($row['备注']??'')) ?: null,'is_enabled'=>!in_array(strtolower(trim((string)($row['是否启用']??'是'))),['否','no','0'],true),'updated_by'=>$context['user']->getKey()];
            if ($loginPassword !== '' && $loginPassword !== '已加密保存') $values['login_password'] = $loginPassword;
            if (in_array($provider,['gmail','163'],true) && $credential !== '' && $credential !== '已加密保存') $values['credential'] = $credential;
            if ($provider === 'outlook') $values['credential'] = null;
            if ($account) $account->update($values); else AssistantMailboxAccount::query()->create([...$values,'assistant_department_id'=>$department->id,'email'=>$email,'created_by'=>$context['user']->getKey()]);
            $saved++;
        }
        $message = "成功导入 {$saved} 个邮箱账号。";
        if ($errors !== []) return back()->with('success', $message)->withErrors(['import_file' => implode('；', array_slice($errors, 0, 5))]);
        return back()->with('success', $message);
    }

    public function update(Request $request, AssistantMailboxAccount $mailboxAccount): RedirectResponse
    {
        $context = $this->context($request);
        abort_if($context instanceof Response, 403);
        $this->authorization->ensureCanManage($context['user']);
        abort_unless($this->scope->canAccessDepartment($context['user'], (int) $mailboxAccount->assistant_department_id), 403);
        $data = $this->validated($request, $mailboxAccount, (int) $mailboxAccount->assistant_department_id);
        $values = ['email' => $data['email'], 'provider' => $data['provider'], 'remark' => $data['remark'] ?? null, 'updated_by' => $context['user']->getKey()];
        if (! empty($data['login_password'])) $values['login_password'] = $this->normalizePassword((string) $data['login_password']);
        if (! in_array($data['provider'], ['gmail', '163'], true)) $values['credential'] = null;
        elseif (! empty($data['credential'])) $values['credential'] = $this->normalizeCredential((string) $data['credential']);
        $mailboxAccount->update($values);
        return back()->with('success', '邮箱账号已更新。');
    }

    public function toggle(Request $request, AssistantMailboxAccount $mailboxAccount): RedirectResponse
    {
        $context = $this->context($request);
        abort_if($context instanceof Response, 403);
        $this->authorization->ensureCanManage($context['user']);
        abort_unless($this->scope->canAccessDepartment($context['user'], (int) $mailboxAccount->assistant_department_id), 403);
        $mailboxAccount->update(['is_enabled' => ! $mailboxAccount->is_enabled, 'updated_by' => $context['user']->getKey()]);
        return back()->with('success', $mailboxAccount->is_enabled ? '邮箱账号已启用。' : '邮箱账号已停用。');
    }

    private function validated(Request $request, ?AssistantMailboxAccount $account, int $departmentId): array
    {
        $provider = (string) $request->input('provider');
        $hasCredential = $account && filled($account->getRawOriginal('credential'));
        $hasLoginPassword = $account && filled($account->getRawOriginal('login_password'));
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:191', Rule::unique(AssistantMailboxAccount::class, 'email')
                ->where(fn ($query) => $query->where('assistant_department_id', $departmentId))
                ->ignore($account?->id)],
            'provider' => ['required', Rule::in(['outlook', 'gmail', '163'])],
            'login_password' => [Rule::requiredIf(! $hasLoginPassword), 'nullable', 'string', 'max:512'],
            'credential' => [Rule::requiredIf(in_array($provider, ['gmail', '163'], true) && ! $hasCredential), 'nullable', 'string', 'min:8', 'max:512'],
            'remark' => ['nullable', 'string', 'max:500'],
        ], ['email.unique' => '该邮箱账号已经存在。', 'login_password.required' => '请填写邮箱登录密码。', 'credential.required' => '请填写邮箱服务商生成的客户端授权码。', 'credential.min' => '客户端授权码长度不正确，请填写邮箱服务商生成的完整授权码，不要填写网页登录密码。']);
        $email = strtolower(trim((string) $data['email']));
        $validDomain = match ($provider) {
            'gmail' => preg_match('/@(gmail|googlemail)\.com$/i', $email),
            '163' => preg_match('/@163\.com$/i', $email),
            default => preg_match('/@(outlook|hotmail|live)\.com$/i', $email),
        };
        if (! $validDomain) back()->withErrors(['email' => '邮箱域名与所选邮箱类型不一致。'])->withInput()->throwResponse();
        $data['email'] = $email;
        return $data;
    }

    private function normalizeCredential(string $credential): string { return preg_replace('/\s+/', '', trim($credential)) ?? ''; }

    private function normalizePassword(string $password): string { return trim($password); }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertAssistantPortal($context['portal']);
        abort_unless($this->authorization->isAssistantDepartmentMember($context['user']), 403);
        return $context;
    }
}
