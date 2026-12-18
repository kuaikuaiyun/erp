<?php

namespace App\Portals\AliExpress\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AliExpressProcurementAccount;
use App\Models\AliExpressProcurementApp;
use App\Portal\Http\Controllers\PortalEntryController;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProcurementConfigurationController extends Controller
{
    private const TIMEZONE = 'Asia/Shanghai';

    private const DATE_FORMAT = 'Y-m-d\TH:i';

    private const EXPIRY_FIELDS = ['access_token_expires_at', 'refresh_token_expires_at'];

    public function __construct(private readonly PortalEntryController $entries)
    {
    }

    public function index(Request $request): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }

        $keyword = $request->query('keyword', '');
        $keyword = is_string($keyword) ? mb_substr(trim($keyword), 0, 191) : '';
        $status = $request->query('status', '');
        $status = in_array($status, ['enabled', 'disabled'], true) ? $status : '';
        $perPage = $request->integer('per_page', 50);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 50;
        $accounts = AliExpressProcurementAccount::query()
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $query->where(fn ($fields) => $fields->where('name', 'like', '%'.$keyword.'%')
                    ->orWhere('buyer_identifier', 'like', '%'.$keyword.'%'));
            })
            ->when($status !== '', fn ($query) => $query->where('is_enabled', $status === 'enabled'))
            ->orderByDesc('id')->paginate($perPage)
            ->appends(array_filter(['keyword' => $keyword, 'status' => $status, 'per_page' => $perPage]));

        $application = AliExpressProcurementApp::query()->find(AliExpressProcurementApp::CONFIGURATION_ID);

        return $this->page('index', $context + compact('application', 'accounts', 'keyword', 'status', 'perPage'));
    }

    public function applicationForm(Request $request): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        if (!$request->ajax()) {
            return redirect()->route('aliexpress.configuration.index');
        }

        return $this->page('application-form', [
            'application' => AliExpressProcurementApp::query()->find(AliExpressProcurementApp::CONFIGURATION_ID),
        ]);
    }

    public function saveApplication(Request $request): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $validator = Validator::make($request->all(), [
            'app_key' => ['required', 'string', 'max:191'],
            'app_secret' => ['required', 'string', 'max:8192'],
            'reference_tax_rate' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'order_memo_enabled' => ['required_with:order_memo_en,order_memo_zh', 'boolean'],
            'order_memo_en' => [Rule::requiredIf($request->boolean('order_memo_enabled')), 'nullable', 'string', 'max:8192'],
            'order_memo_zh' => [Rule::requiredIf($request->boolean('order_memo_enabled')), 'nullable', 'string', 'max:8192'],
        ], [], __('aliexpress.configuration.fields'));
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        AliExpressProcurementApp::query()->updateOrCreate(['id' => AliExpressProcurementApp::CONFIGURATION_ID], $validator->validated());

        return $this->saved($request);
    }

    public function accountForm(Request $request, ?int $account = null): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        if (!$request->ajax()) {
            return redirect()->route('aliexpress.configuration.index');
        }

        return $this->page('account-form', [
            'account' => $this->account($account), 'expiryFields' => self::EXPIRY_FIELDS,
            'timezone' => self::TIMEZONE, 'dateFormat' => self::DATE_FORMAT,
        ]);
    }

    public function saveAccount(Request $request, ?int $account = null): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $model = $this->account($account);
        $identifier = Rule::unique(AliExpressProcurementAccount::class, 'buyer_identifier');
        if ($model->exists) {
            $identifier->ignore($model);
        }
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:191'],
            'buyer_identifier' => ['required', 'string', 'max:191', $identifier],
            'access_token' => ['required', 'string', 'max:8192'],
            'refresh_token' => ['nullable', 'string', 'max:8192'],
            'access_token_expires_at' => ['nullable', 'date_format:'.self::DATE_FORMAT],
            'refresh_token_expires_at' => ['nullable', 'date_format:'.self::DATE_FORMAT],
            'is_enabled' => ['required', 'boolean'],
        ], [], __('aliexpress.configuration.fields'));
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        foreach (self::EXPIRY_FIELDS as $field) {
            $date = $data[$field] ?? null;
            $data[$field] = $date === null ? null : Carbon::createFromFormat(self::DATE_FORMAT, $date, self::TIMEZONE)
                ->startOfMinute()->utc();
        }

        try {
            $model->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            return response()->json(['errors' => [
                'buyer_identifier' => [__('aliexpress.configuration.duplicate_account')],
            ]], 422);
        }

        return $this->saved($request);
    }

    private function context(Request $request): array|Response
    {
        $context = $this->entries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($context['portal']->code === 'caigou', 404);
        abort_unless((int) $context['user']->getKey() === 1 && $context['user']->isAdministrator(), 403);
        abort_unless($context['portal']->menus->contains(
            fn ($menu) => $menu->code === 'aliexpress_procurement_configuration' && $menu->is_enabled,
        ), 403);
        app()->setLocale('zh-CN');

        return $context;
    }

    private function account(?int $id): AliExpressProcurementAccount
    {
        return $id === null ? new AliExpressProcurementAccount(['is_enabled' => true])
            : AliExpressProcurementAccount::query()->findOrFail($id);
    }

    private function page(string $name, array $data): Response
    {
        return response()->view('portals.aliexpress.configuration.'.$name, $data)
            ->header('Cache-Control', 'private, no-store');
    }

    private function saved(Request $request): Response
    {
        $request->session()->flash('success', __('aliexpress.configuration.saved'));

        return $request->expectsJson() ? response()->json(['saved' => true])
            : redirect()->route('aliexpress.configuration.index');
    }
}
