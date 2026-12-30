<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantOperationManual;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\ProductRequests\ProductRequestAccessService;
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
        private readonly ProductRequestAccessService $productRequestAccess,
    ) {
    }

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $portalCode = (string) $context['portal']->code;
        $subscriptionPortal = $this->isSubscriptionPortal($context);
        $assistantPortal = $this->isAssistantPortal($context);
        if ($assistantPortal) {
            $this->authorization->ensureCanViewShopifyAnalytics($context['user']);
        }

        $allManuals = AssistantOperationManual::query()
            ->where('portal_code', $portalCode)
            ->orderByRaw('CASE WHEN sort_order > 0 THEN sort_order ELSE 999999 END')
            ->orderBy('id')
            ->get();
        $subscriptionCategories = collect($this->subscriptionCategories())
            ->merge($allManuals->pluck('category'))
            ->map(fn ($category): string => trim((string) $category))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $allManuals->each(function (AssistantOperationManual $item): void {
            $summaryHtml = preg_replace('/<(?:style|script)\\b[^>]*>.*?<\\/(?:style|script)>/is', '', (string) $item->html_content) ?: '';
            $plainText = trim(preg_replace('/\\s+/u', ' ', html_entity_decode(strip_tags($summaryHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: '');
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
        $manual = $selectedId > 0 ? $manuals->firstWhere('id', $selectedId) : null;

        return view('portals.assistant.operation-manuals.index', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $context['user'],
            'manuals' => $manuals,
            'manualTotal' => $allManuals->count(),
            'manualKeyword' => $keyword,
            'manual' => $manual,
            'canManageManuals' => $this->canManageManuals($context['user'], $portalCode),
            'isSubscriptionPortal' => $subscriptionPortal,
            'isProcurementPortal' => $this->isProcurementPortal($context),
            'isWarehousePortal' => $this->isWarehousePortal($context),
            'manualPortalTitle' => $this->manualPortalTitle($portalCode),
            'manualPortalSubtitle' => $this->manualPortalSubtitle($portalCode),
            'manualCategories' => $subscriptionPortal ? $manuals->groupBy(fn (AssistantOperationManual $item): string => trim((string) ($item->category ?: '未分类'))) : collect(),
            'subscriptionCategories' => $subscriptionCategories,
            ...$this->manualRouteNames($portalCode),
        ]);
    }

    public function show(Request $request, AssistantOperationManual $manual): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $this->ensureManualBelongsToPortal($manual, $context);
        $portalCode = (string) $context['portal']->code;
        $subscriptionPortal = $this->isSubscriptionPortal($context);
        $assistantPortal = $this->isAssistantPortal($context);
        if ($assistantPortal) {
            $this->authorization->ensureCanViewShopifyAnalytics($context['user']);
        }

        return view('portals.assistant.operation-manuals.show', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $context['user'],
            'manual' => $manual->setAttribute('display_html', $this->prepareHtmlForDisplay((string) $manual->html_content)),
            'canManageManuals' => $this->canManageManuals($context['user'], $portalCode),
            'isSubscriptionPortal' => $subscriptionPortal,
            'isProcurementPortal' => $this->isProcurementPortal($context),
            'isWarehousePortal' => $this->isWarehousePortal($context),
            'manualPortalTitle' => $this->manualPortalTitle($portalCode),
            'manualPortalSubtitle' => $this->manualPortalSubtitle($portalCode),
            ...$this->manualRouteNames($portalCode),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->ensureCanManageManuals($context);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'category' => [$this->isCategorizedPortal($context) ? 'required' : 'nullable', 'string', 'max:100'],
            'manual_file' => ['required', 'file', 'mimes:html,htm', 'max:20480'],
        ], [
            'title.required' => '请输入操作手册标题。',
            'manual_file.required' => '请选择 HTML 操作手册文件。',
            'manual_file.mimes' => '仅支持 HTML 文件。',
            'manual_file.max' => '操作手册不能超过 20MB。',
        ]);

        $html = $this->sanitizeHtml((string) $validated['manual_file']->get());
        abort_if(trim(strip_tags($html)) === '', 422, '操作手册没有可展示的内容。');

        AssistantOperationManual::query()->create([
            'portal_code' => (string) $context['portal']->code,
            'category' => $this->isCategorizedPortal($context) ? trim((string) ($validated['category'] ?? '其他')) : null,
            'sort_order' => 0,
            'title' => trim($validated['title']),
            'html_content' => $html,
            'original_filename' => Str::limit((string) $validated['manual_file']->getClientOriginalName(), 191, ''),
            'uploaded_by' => $context['user']->getKey(),
            'uploaded_by_name' => (string) ($context['user']->name ?: $context['user']->username),
        ]);

        return redirect()->route($this->manualRouteNames((string) $context['portal']->code)['indexRoute'])->with('success', '操作手册上传成功。');
    }

    public function update(Request $request, AssistantOperationManual $manual): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->ensureCanManageManuals($context);
        $this->ensureManualBelongsToPortal($manual, $context);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'category' => [$this->isCategorizedPortal($context) ? 'required' : 'nullable', 'string', 'max:100'],
            'manual_file' => ['required', 'file', 'mimes:html,htm', 'max:20480'],
        ], [
            'title.required' => '请输入操作手册标题。',
            'manual_file.required' => '请选择新的 HTML 操作手册文件。',
            'manual_file.mimes' => '仅支持 HTML 文件。',
            'manual_file.max' => '操作手册不能超过 20MB。',
        ]);

        $html = $this->sanitizeHtml((string) $validated['manual_file']->get());
        abort_if(trim(strip_tags($html)) === '', 422, '操作手册没有可展示的内容。');

        $manual->update([
            'portal_code' => (string) $context['portal']->code,
            'category' => $this->isCategorizedPortal($context) ? trim((string) ($validated['category'] ?? $manual->category ?: '其他')) : $manual->category,
            'title' => trim($validated['title']),
            'html_content' => $html,
            'original_filename' => Str::limit((string) $validated['manual_file']->getClientOriginalName(), 191, ''),
            'uploaded_by' => $context['user']->getKey(),
            'uploaded_by_name' => (string) ($context['user']->name ?: $context['user']->username),
        ]);

        return redirect()->route($this->manualRouteNames((string) $context['portal']->code)['indexRoute'])->with('success', '操作手册已更新，原页面内容已覆盖。');
    }

    public function destroy(Request $request, AssistantOperationManual $manual): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->ensureCanManageManuals($context);
        $this->ensureManualBelongsToPortal($manual, $context);

        $manual->delete();

        return redirect()->route($this->manualRouteNames((string) $context['portal']->code)['indexRoute'])->with('success', '操作手册已删除。');
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        abort_unless(in_array($context['portal']->code, [AssistantPortalAuthorizationService::PORTAL_CODE, 'yunying', 'caigou', 'cangku'], true), 404);

        return $context;
    }

    private function isSubscriptionPortal(array $context): bool
    {
        return (string) $context['portal']->code === 'yunying';
    }

    private function isProcurementPortal(array $context): bool
    {
        return (string) $context['portal']->code === 'caigou';
    }

    private function isWarehousePortal(array $context): bool
    {
        return (string) $context['portal']->code === 'cangku';
    }

    private function isAssistantPortal(array $context): bool
    {
        return (string) $context['portal']->code === AssistantPortalAuthorizationService::PORTAL_CODE;
    }

    private function isCategorizedPortal(array $context): bool
    {
        return $this->isSubscriptionPortal($context);
    }

    private function manualPortalTitle(string $portalCode): string
    {
        return match ($portalCode) {
            'yunying' => '订阅运营操作手册',
            'caigou' => '录入审核操作手册',
            'cangku' => '仓库操作手册',
            default => '操作手册',
        };
    }

    private function manualPortalSubtitle(string $portalCode): string
    {
        return match ($portalCode) {
            'yunying' => '订阅运营系统业务操作说明',
            'caigou' => '录入审核部门业务操作说明',
            'cangku' => '仓库系统业务操作说明',
            default => '助理系统业务操作说明',
        };
    }

    private function ensureManualBelongsToPortal(AssistantOperationManual $manual, array $context): void
    {
        abort_unless((string) $manual->portal_code === (string) $context['portal']->code, 404);
    }

    private function canManageManuals($user, string $portalCode): bool
    {
        if ($portalCode === 'caigou') {
            return $this->productRequestAccess->canImportLinkSkus($user);
        }

        if ($portalCode === 'cangku') {
            return $user->isAdministrator() || strcasecmp((string) $user->username, 'kky_boss') === 0;
        }

        if ($portalCode === 'yunying') {
            return strcasecmp((string) $user->username, 'kky_boss') === 0;
        }

        return $this->authorization->canManageAllDomainStores($user);
    }

    private function ensureCanManageManuals(array $context): void
    {
        $portalCode = (string) $context['portal']->code;
        if (in_array($portalCode, ['yunying', 'caigou', 'cangku'], true)) {
            abort_unless($this->canManageManuals($context['user'], $portalCode), 403);

            return;
        }

        $this->authorization->ensureCanManage($context['user']);
        abort_unless($this->authorization->canManageAllDomainStores($context['user']), 403);
    }

    /** @return array{indexRoute:string,showRoute:string,storeRoute:string,updateRoute:string,destroyRoute:string} */
    private function manualRouteNames(string $portalCode): array
    {
        $prefix = match ($portalCode) {
            'yunying' => 'operation.operation-manuals',
            'caigou' => 'procurement.operation-manuals',
            'cangku' => 'warehouse.operation-manuals',
            default => 'assistant.operation-manuals',
        };

        return [
            'indexRoute' => $prefix.'.index',
            'showRoute' => $prefix.'.show',
            'storeRoute' => $prefix.'.store',
            'updateRoute' => $prefix.'.update',
            'destroyRoute' => $prefix.'.destroy',
        ];
    }

    /** @return list<string> */
    private function subscriptionCategories(): array
    {
        return [
            '运营选品及审核',
            'AI开品系统教程',
            '运营录入系统教程',
            'Shopify 项目店铺',
            '运营广告相关内容',
            '工具类',
        ];
    }

    private function sanitizeHtml(string $html): string
    {
        $html = $this->unwrapPortalManualShell($html);
        // Preserve the small amount of JavaScript and iframe markup used by
        // nested tutorial pages. Standalone manuals remain script-free.
        $hasNestedPages = preg_match('/<(?:iframe|frame)\b|\bdata-src\s*=/iu', $html) === 1;
        $hasInteractiveContent = preg_match('/<dialog\b|\bdata-step\s*=|\bdata-check\s*=|\bdata-open\s*=|\bid=["\']guide-data["\']|\blocalStorage\b|\bwindow\.print\b|\bshowModal\s*\(|\baddEventListener\s*\(/iu', $html) === 1;
        if (!$hasNestedPages && !$hasInteractiveContent) {
            $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?: '';
            $html = preg_replace('/<(?:iframe|object|embed)\b[^>]*>.*?<\/(?:iframe|object|embed)>/is', '', $html) ?: '';
            $html = preg_replace('/<(?:iframe|object|embed)\b[^>]*\/?\s*>/is', '', $html) ?: '';
        } else {
            $html = preg_replace('/<(?:object|embed)\b[^>]*>.*?<\/(?:object|embed)>/is', '', $html) ?: '';
            $html = preg_replace('/<(?:object|embed)\b[^>]*\/?\s*>/is', '', $html) ?: '';
        }
        // Keep the uploaded document structure intact. strip_tags() changes full
        // documents into fragments and breaks CSS layout in srcdoc rendering.
        $html = preg_replace('/\\s+on[a-z]+\\s*=\\s*("[^"]*"|\'[^\']*\'|[^\\s>]+)/iu', '', $html) ?: '';
        // The public tutorials include a floating link back to the public
        // knowledge base. Inside the assistant portal that relative link
        // points back into the portal and creates a recursively nested page.
        $html = preg_replace('/<a\\b[^>]*href\\s*=\\s*["\'][^"\']*assistant-tutorials\\.html[^"\']*["\'][^>]*>.*?<\\/a>/isu', '', $html) ?: '';
        $html = preg_replace_callback('/\\s+style\\s*=\\s*("[^"]*"|\'[^\']*\'|[^\\s>]+)/iu', function (array $match): string {
            $value = trim($match[1], "\\\"'");
            if (preg_match('/(?:expression\\s*\\(|url\\s*\\(.*?(?:javascript|data|vbscript):|behavior\\s*:|@import)/iu', $value)) return '';
            return ' style="'.e($value).'"';
        }, $html) ?: '';
        $html = preg_replace_callback("/\\s+(href|src|action|data-src)\\s*=\\s*(\"[^\"]*\"|'[^']*'|[^\\s>]+)/iu", function (array $match): string {
            $attribute = strtolower($match[1]);
            $value = html_entity_decode(trim($match[2], "\\\"'"), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Uploaded manuals commonly embed screenshots as Base64 data URLs.
            // Keep safe raster images in src attributes, while blocking data URLs
            // everywhere else and rejecting script-capable protocols.
            if ($attribute === 'src' && preg_match('/^data:image\\/(?:png|jpe?g|gif|webp);base64,[a-z0-9+\\/=\\s]+$/i', $value)) {
                return ' src="'.e($value).'"';
            }
            if (preg_match('/^(?:javascript|vbscript|data):/i', $value)) return '';
            if (in_array($attribute, ['src', 'data-src'], true)) {
                $value = $this->resolveNestedReference($value);
            }
            return ' '.$match[1].'="'.e($value).'"';
        }, $html) ?: '';

        // The portal displays manuals inside a full-width iframe. Some browsers
        // report that iframe as a narrow CSS viewport, which activates the source
        // mobile rule and moves the article below the directory. Keep the desktop
        // two-column tutorial layout inside the manual viewer.
        $layoutFix = $this->embeddedLayoutFix();
        if (stripos($html, '</head>') !== false) {
            $html = preg_replace('/<\\/head>/i', $layoutFix.'</head>', $html, 1) ?: $html;
        } else {
            $html .= $layoutFix;
        }

        return $html;
    }

    private function resolveNestedReference(string $value): string
    {
        if ($value === '' || preg_match('/^(?:[a-z][a-z0-9+.-]*:|\/\/|#)/iu', $value)) {
            return $value;
        }

        $path = ltrim($value, './');
        if (preg_match('/\.html(?:[?#].*)?$/iu', $path)) {
            return 'https://www.kuaiyun888.com/blog/'.$path;
        }

        // Resolve same-directory image and video references from uploaded tutorials.
        if (preg_match('/\\.(?:png|jpe?g|gif|webp|svg|mp4|webm|mov|m4v|ogg|mp3|wav)(?:[?#].*)?$/iu', $path)) {
            return 'https://www.kuaiyun888.com/blog/'.$path;
        }

        return $value;
    }

    private function prepareHtmlForDisplay(string $html): string
    {
        $html = $this->unwrapPortalManualShell($html);
        // Older uploads were stored with a malformed "< html>" prefix and
        // without the embedded layout override. Repair those records at render
        // time so they do not require another upload just to display correctly.
        $html = preg_replace('/^\\s*<\\s+html>\\s*/iu', '', $html) ?: $html;
        $html = preg_replace('/Shopify\\s+下店操作教程/iu', '', $html) ?: $html;
        $html = preg_replace('/<a\\b[^>]*href\\s*=\\s*["\'][^"\']*assistant-tutorials\\.html[^"\']*["\'][^>]*>.*?<\\/a>/isu', '', $html) ?: $html;
        $html = $this->rewriteRelativeAssetReferences($html);
        // Append the override after the uploaded document so it wins over
        // legacy media queries and previously stored layout-fix styles.
        $html .= $this->embeddedLayoutFix();

        return $html;
    }

    private function rewriteRelativeAssetReferences(string $html): string
    {
        return preg_replace_callback("/\\s+(src|data-src)\\s*=\\s*(\"[^\"]*\"|\'[^\']*\'|[^\\s>]+)/iu", function (array $match): string {
            $value = html_entity_decode(trim($match[2], "\\\"'"), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Manuals are rendered inside an iframe srcdoc. Root-relative
            // assets otherwise resolve against about:srcdoc and appear broken.
            $resolved = str_starts_with($value, '/')
                ? url($value)
                : $this->resolveNestedReference($value);
            return ' '.$match[1].'="'.e($resolved).'"';
        }, $html) ?: $html;
    }
    private function unwrapPortalManualShell(string $html): string
    {
        // A page saved from the portal detail view can contain the portal's
        // own manual-detail iframe. Unwrap it so the portal is not rendered
        // recursively inside the tutorial body.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            if (! preg_match('/<iframe\\b[^>]*class\\s*=\\s*["\'][^"\']*\\bmanual-detail-frame\\b[^"\']*["\'][^>]*\\bsrcdoc\\s*=\\s*["\'](.*?)["\']/isu', $html, $match)) {
                break;
            }

            $unwrapped = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (trim($unwrapped) === '' || $unwrapped === $html) break;
            $html = $unwrapped;
        }

        return $html;
    }

    private function embeddedLayoutFix(): string
    {
        return '<style data-assistant-layout-fix>main:not(.layout){width:min(1280px,calc(100% - 48px))!important;max-width:1280px!important}main.layout{display:flex!important;flex-direction:row!important;align-items:flex-start!important;gap:28px!important;padding:0 24px!important;width:100%!important;max-width:1480px!important}.layout>.sidebar{display:block!important;position:sticky!important;top:20px!important;flex:0 0 285px!important;width:285px!important;margin:0!important}.layout>.content{display:block!important;flex:1 1 auto!important;width:auto!important;min-width:0!important}.nav{display:block!important}.grid{grid-template-columns:repeat(3,minmax(0,1fr))!important}.shots{grid-template-columns:repeat(2,minmax(0,1fr))!important}</style>';
    }
}




