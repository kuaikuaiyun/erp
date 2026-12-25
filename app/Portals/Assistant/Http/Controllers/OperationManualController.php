<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantOperationManual;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class OperationManualController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
    ) {
    }

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $this->authorization->ensureCanViewShopifyAnalytics($context['user']);

        $allManuals = AssistantOperationManual::query()->orderBy('id')->get();
        $allManuals->each(function (AssistantOperationManual $item): void {
            $plainText = trim(preg_replace('/\\s+/u', ' ', html_entity_decode(strip_tags((string) $item->html_content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: '');
            $item->setAttribute('summary', Str::limit($plainText, 128));
            $item->setAttribute('chapter_count', preg_match_all('/<h[1-6]\\b/i', (string) $item->html_content) ?: 0);
            $item->setAttribute('image_count', preg_match_all('/<img\\b/i', (string) $item->html_content) ?: 0);
        });
        $keyword = trim((string) $request->query('q', ''));
        $manuals = $keyword === ''
            ? $allManuals
            : $allManuals->filter(function (AssistantOperationManual $item) use ($keyword): bool {
                return Str::contains(mb_strtolower($item->title . ' ' . $item->original_filename . ' ' . $item->summary), mb_strtolower($keyword));
            })->values();
        $selectedId = (int) $request->integer('manual');
        $manual = $manuals->firstWhere('id', $selectedId) ?: $manuals->first();

        return view('portals.assistant.operation-manuals.index', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $context['user'],
            'manuals' => $manuals,
            'manualTotal' => $allManuals->count(),
            'manualKeyword' => $keyword,
            'manual' => $manual,
            'canManageManuals' => $this->authorization->canManageAllDomainStores($context['user']),
        ]);
    }

    public function show(Request $request, AssistantOperationManual $manual): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $this->authorization->ensureCanViewShopifyAnalytics($context['user']);

        return view('portals.assistant.operation-manuals.show', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $context['user'],
            'manual' => $manual,
            'canManageManuals' => $this->authorization->canManageAllDomainStores($context['user']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->authorization->ensureCanManage($context['user']);
        abort_unless($this->authorization->canManageAllDomainStores($context['user']), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'manual_file' => ['required', 'file', 'mimes:html,htm', 'max:5120'],
        ], [
            'title.required' => '请输入操作手册标题。',
            'manual_file.required' => '请选择 HTML 操作手册文件。',
            'manual_file.mimes' => '仅支持 HTML 文件。',
            'manual_file.max' => '操作手册不能超过 5MB。',
        ]);

        $html = $this->sanitizeHtml((string) $validated['manual_file']->get());
        abort_if(trim(strip_tags($html)) === '', 422, '操作手册没有可展示的内容。');

        AssistantOperationManual::query()->create([
            'title' => trim($validated['title']),
            'html_content' => $html,
            'original_filename' => Str::limit((string) $validated['manual_file']->getClientOriginalName(), 191, ''),
            'uploaded_by' => $context['user']->getKey(),
            'uploaded_by_name' => (string) ($context['user']->name ?: $context['user']->username),
        ]);

        return redirect()->route('assistant.operation-manuals.index')->with('success', '操作手册上传成功。');
    }

    public function update(Request $request, AssistantOperationManual $manual): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->authorization->ensureCanManage($context['user']);
        abort_unless($this->authorization->canManageAllDomainStores($context['user']), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'manual_file' => ['nullable', 'file', 'mimes:html,htm', 'max:5120'],
        ], [
            'title.required' => '请输入操作手册标题。',
            'manual_file.mimes' => '仅支持 HTML 文件。',
            'manual_file.max' => '操作手册不能超过 5MB。',
        ]);

        $changes = ['title' => trim($validated['title'])];
        if ($request->hasFile('manual_file')) {
            $html = $this->sanitizeHtml((string) $validated['manual_file']->get());
            abort_if(trim(strip_tags($html)) === '', 422, '操作手册没有可展示的内容。');
            $changes['html_content'] = $html;
            $changes['original_filename'] = Str::limit((string) $validated['manual_file']->getClientOriginalName(), 191, '');
        }
        $changes['uploaded_by'] = $context['user']->getKey();
        $changes['uploaded_by_name'] = (string) ($context['user']->name ?: $context['user']->username);
        $manual->update($changes);

        return redirect()->route('assistant.operation-manuals.index', ['manual' => $manual->getKey()])->with('success', '操作手册已更新。');
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertAssistantPortal($context['portal']);

        return $context;
    }

    private function sanitizeHtml(string $html): string
    {
        $allowed = '<h1><h2><h3><h4><h5><h6><p><br><hr><div><span><ul><ol><li><table><thead><tbody><tfoot><tr><th><td><blockquote><pre><code><b><strong><em><i><u><s><small><a><img><figure><figcaption><section><article><dl><dt><dd>';
        $html = strip_tags($html, $allowed);
        $html = preg_replace("/\\s+(?:on[a-z]+|style)\\s*=\\s*(\"[^\"]*\"|'[^']*'|[^\\s>]+)/iu", '', $html) ?: '';
        $html = preg_replace_callback("/\\s+(href|src|action)\\s*=\\s*(\"[^\"]*\"|'[^']*'|[^\\s>]+)/iu", function (array $match): string {
            $value = trim($match[2], "\\\"'");
            if (preg_match('/^(?:javascript|vbscript|data):/i', $value)) return '';
            return ' '.$match[1].'="'.e($value).'"';
        }, $html) ?: '';

        return $html;
    }
}
