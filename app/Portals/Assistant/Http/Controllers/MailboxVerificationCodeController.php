<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantMailboxAccount;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantAdvertisingScopeService;
use App\Portals\Assistant\MailboxVerificationCodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class MailboxVerificationCodeController extends Controller
{
    public function __construct(private readonly PortalEntryController $portalEntries, private readonly AssistantPortalAuthorizationService $authorization, private readonly AssistantAdvertisingScopeService $scope, private readonly MailboxVerificationCodeService $mailbox) {}

    public function index(Request $request): Response|View { return $this->page($request); }

    public function fetch(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $rateKey = 'assistant-mailbox-code:'.(int) $context['user']->getKey().'|'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($rateKey, 10), 429, '请求过于频繁，请一分钟后再试。');
        RateLimiter::hit($rateKey, 60);
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $data = $request->validate([
            'mailbox_account_id' => ['required', 'integer'],
            'hours' => ['required', 'integer', Rule::in([1, 6, 24, 72])],
        ], ['mailbox_account_id.required' => '请选择邮箱账号。']);
        $account = AssistantMailboxAccount::query()->whereKey($data['mailbox_account_id'])->where('assistant_department_id', $department->id)->where('is_enabled', true)->first();
        if (! $account) return $this->page($request, null, '所选邮箱账号不存在或已停用。', $data);

        $result = null;
        $mailboxError = null;
        try {
            if (in_array($account->provider, ['gmail', '163'], true)) {
                $credential = (string) $account->credential;
                if ($credential === '') throw new \RuntimeException('该邮箱尚未配置客户端授权码。');
                $host = $account->provider === '163' ? 'imap.163.com' : 'imap.gmail.com';
                $result = $this->mailbox->latest($account->email, $credential, $host, (int) $data['hours']);
                $result['account'] = $account->email;
                $result['read_method'] = $account->provider === '163' ? '163 IMAP（直接读取）' : 'Gmail IMAP（直接读取）';
            } else {
                $result = $this->mailbox->latestForwarded($account->email, (int) $data['hours']);
                $result['read_method'] = '统一转发收件箱';
            }
        } catch (\Throwable $exception) {
            report($exception);
            $mailboxError = $exception instanceof \RuntimeException ? $exception->getMessage() : '邮箱凭据无法读取，请管理员重新保存该账号。';
        } finally {
            unset($credential);
        }
        return $this->page($request, $result, $mailboxError, $data);
    }

    private function page(Request $request, ?array $result = null, ?string $mailboxError = null, array $input = []): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $accounts = AssistantMailboxAccount::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->orderBy('provider')->orderBy('email')->get(['id', 'email', 'provider']);
        return response()->view('portals.assistant.mailbox-verification-code.index', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'], 'accounts' => $accounts, 'assistantDepartments' => $this->scope->departmentsFor($context['user']), 'selectedAssistantDepartment' => $department,
            'result' => $result, 'mailboxError' => $mailboxError, 'input' => $input,
            'forwardingAddress' => (string) config('services.forwarded_mailbox.address'), 'mailboxConfigured' => $this->mailbox->forwardedMailboxConfigured(),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertAssistantPortal($context['portal']);
        abort_unless($this->authorization->isAssistantDepartmentMember($context['user']), 403);
        return $context;
    }
}
