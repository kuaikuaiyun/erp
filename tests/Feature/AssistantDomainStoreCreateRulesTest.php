<?php

namespace Tests\Feature;

use App\Models\AssistantDomainStore;
use App\Portals\Assistant\Http\Controllers\DomainStoreController;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class AssistantDomainStoreCreateRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('zh-CN');
    }

    private function rules(string $method): array
    {
        $controller = (new \ReflectionClass(DomainStoreController::class))->newInstanceWithoutConstructor();
        return (new \ReflectionMethod($controller, $method))->invoke($controller);
    }

    private function valid(): array
    {
        return [
            'shop_name' => 'Test', 'domain' => 'example.com', 'domain_check_status' => 'not_checked',
            'team' => ['Team'], 'project' => 'Project', 'shop_status' => 'in_use',
            'site_builder' => 'nbc', 'shop_login_url' => 'admin.example.com', 'domain_expires_at' => '2027-11-21', 'email_bound' => '0',
        ];
    }

    public function test_create_requires_expiry_builder_and_explicit_email_choice(): void
    {
        $data = $this->valid();
        $data['shop_status'] = array_key_first(AssistantDomainStore::shopStatusLabels());
        $rules = $this->rules('createRules');
        self::assertFalse(Validator::make($data, $rules)->fails());
        foreach (['site_builder', 'domain_expires_at', 'email_bound'] as $field) {
            $missing = $data;
            unset($missing[$field]);
            self::assertArrayHasKey($field, Validator::make($missing, $rules)->errors()->toArray());
            $missing[$field] = '';
            self::assertArrayHasKey($field, Validator::make($missing, $rules)->errors()->toArray());
        }
        foreach (['0', '1', false, true] as $choice) {
            self::assertFalse(Validator::make(array_replace($data, ['email_bound' => $choice]), $rules)->fails());
        }
        self::assertTrue(Validator::make(array_replace($data, ['domain_expires_at' => 'invalid-date']), $rules)->fails());
    }

    public function test_login_url_follows_builder_for_form_saves_and_imports(): void
    {
        foreach (['createRules', 'storeRules', 'importRules'] as $method) {
            $rules = $this->rules($method);
            $row = $this->valid();
            unset($row['shop_login_url']);
            foreach (['nbc', ' Shopify ', 'shopline', 'xshoppy', 'xshopy', 'ShopYY'] as $builder) {
                $row['site_builder'] = $builder;
                foreach ([$row, $row + ['shop_login_url' => null], $row + ['shop_login_url' => '  ']] as $empty) {
                    self::assertSame(['shop_login_url'], Validator::make($empty, $rules)->errors()->keys(), $method.' '.$builder);
                }
                self::assertTrue(Validator::make($row + ['shop_login_url' => 'admin.example.com'], $rules)->passes());
            }
            foreach (['店匠', '超店', 'custom'] as $builder) {
                $row['site_builder'] = $builder;
                self::assertTrue(Validator::make($row, $rules)->passes());
            }
        }
    }

    public function test_login_url_marker_and_required_flag_match_on_first_render(): void
    {
        foreach (['create', 'edit'] as $mode) {
            foreach (['nbc' => 1, 'xshopy' => 1, '店匠' => 0, '' => 0] as $builder => $required) {
                $xpath = $this->form($mode, false, [], ['site_builder' => $builder]);
                self::assertSame($required, $xpath->query('//input[@name="shop_login_url"][@required]')->length);
                self::assertSame($required, $xpath->query('//*[@data-login-marker][not(@hidden)]')->length);
                self::assertSame($required, $xpath->query('//*[@data-store-required-field="shop_login_url"]')->length);
            }
        }
    }

    public function test_expiry_and_builder_remain_optional_for_edits_and_required_for_imports(): void
    {
        $data = $this->valid();
        $data['shop_status'] = array_key_first(AssistantDomainStore::shopStatusLabels());
        unset($data['site_builder'], $data['domain_expires_at']);
        self::assertFalse(Validator::make($data, $this->rules('storeRules'))->fails());
        $data['owner_user_id'] = 1;
        $data['operation_department_id'] = 1;
        $errors = Validator::make($data, $this->rules('importRules'))->errors();
        self::assertTrue($errors->has(['site_builder', 'domain_expires_at']));
        self::assertFalse($errors->has('domain_check_status'));
    }

    private function form(string $mode, mixed $emailBound = null, array $errors = [], array $attributes = [], bool $manage = true): \DOMXPath
    {
        $bag = new ViewErrorBag();
        $bag->put('default', new \Illuminate\Support\MessageBag($errors));
        app('view')->share('errors', $bag);
        $store = new AssistantDomainStore([
            ...$attributes,
            'email_bound' => $emailBound,
            'domain_check_status' => AssistantDomainStore::DOMAIN_CHECK_NOT_CHECKED,
            'shop_status' => array_key_first(AssistantDomainStore::shopStatusLabels()),
        ]);
        $store->id = 1;
        $html = view('portals.assistant.domain-stores.form', [
            'store' => $store, 'formMode' => $mode, 'modalForm' => true,
            'canAssignStoreOwner' => false, 'canManageQuickOptions' => $manage, 'canManageDepartmentAccess' => false,
            'domainCheckLabels' => AssistantDomainStore::domainCheckLabels(),
            'shopStatusLabels' => AssistantDomainStore::shopStatusLabels(),
            'quickOptions' => ['project' => ['Preset'], 'erp' => ['Custom']], 'siteBuilderOptions' => AssistantDomainStore::siteBuilderOptions(),
            'erpOptions' => [], 'creditCardOptions' => [], 'walletOptions' => [], 'paypalOptions' => [], 'otherPaymentOptions' => [],
        ])->render();
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new \DOMXPath($dom);
    }

    public function test_create_form_has_no_email_selection_and_requires_new_fields(): void
    {
        $xpath = $this->form('create');
        self::assertSame('', $xpath->evaluate('string(//input[@name="email_bound"]/@value)'));
        self::assertSame(0, $xpath->query('//input[@name="email_bound"]/../button[contains(@class,"is-selected")]')->length);
        foreach (['domain_expires_at', 'site_builder'] as $field) {
            self::assertSame(1, $xpath->query('//*[@name="'.$field.'"][@required]')->length);
            self::assertSame(1, $xpath->query('//*[@data-store-required-field="'.$field.'"]')->length);
        }
        self::assertSame(1, $xpath->query('//*[@data-store-required-field="email_bound"]')->length);
    }

    public function test_edit_keeps_existing_no_choice_and_optional_fields(): void
    {
        $xpath = $this->form('edit', false);
        self::assertSame('0', $xpath->evaluate('string(//input[@name="email_bound"]/@value)'));
        self::assertSame(1, $xpath->query('//input[@name="email_bound"]/../button[@data-option-value="0"][contains(@class,"is-selected")]')->length);
        foreach (['domain_expires_at', 'site_builder'] as $field) {
            self::assertSame(0, $xpath->query('//*[@name="'.$field.'"][@required]')->length);
            self::assertSame(0, $xpath->query('//*[@data-store-required-field="'.$field.'"]')->length);
        }
    }

    public function test_single_store_editor_field_order_and_quick_options_without_assignment_permission(): void
    {
        foreach (['create', 'edit'] as $mode) {
            $xpath = $this->form($mode);
            $groups = $xpath->query('//div[contains(@class,"assistant-editor-grid")]');
            self::assertCount(3, $groups);
            foreach ([
                ['shop_name', 'domain', 'shop_login_url', 'email', 'domain_expires_at', 'email_bound'],
                ['site_builder', 'erp', 'credit_card', 'wallet', 'paypal', 'other_payment'],
                ['project', 'team', 'store-region', 'user_name', 'owner_effective_at'],
            ] as $index => $fields) {
                $labels = $xpath->query('./div/label/@for', $groups->item($index));
                self::assertSame($fields, array_map(fn ($label) => $label->value, iterator_to_array($labels)));
            }
            self::assertCount(0, $xpath->query('//*[@name="domain_check_status" or @data-email-purchase-status]'));
            self::assertCount(7, $xpath->query('//select[@data-store-picker and @data-store-quick]'));
            self::assertCount(1, $xpath->query('//select[@multiple and @name="erp[]"]'));
            self::assertCount(1, $xpath->query('//select[@name="project" and @required]/option[@data-removable]'));
            self::assertCount(1, $xpath->query('//input[@id="team" and @readonly]'));
        }
    }

    public function test_old_values_survive_when_presets_are_removed_and_management_is_unavailable(): void
    {
        $xpath = $this->form('edit', attributes: [
            'project' => 'Legacy', 'erp' => ['Old ERP', 'Custom'], 'wallet' => 'Archived wallet',
        ], manage: false);
        self::assertCount(0, $xpath->query('//*[@data-removable]'));
        foreach (['project' => 'Legacy', 'wallet' => 'Archived wallet'] as $field => $value) {
            self::assertSame($value, $xpath->evaluate('string(//select[@id="'.$field.'"]/option[@selected]/@value)'));
        }
        self::assertCount(2, $xpath->query('//select[@id="erp"]/option[@selected]'));
    }

    public function test_create_keeps_email_no_choice_after_validation_failure(): void
    {
        request()->setLaravelSession(session()->driver());
        session()->flashInput(['email_bound' => '0']);
        $xpath = $this->form('create');
        self::assertSame('0', $xpath->evaluate('string(//input[@name="email_bound"]/@value)'));
        self::assertSame(1, $xpath->query('//input[@name="email_bound"]/../button[@data-option-value="0"][contains(@class,"is-selected")]')->length);
    }

    public function test_form_renders_all_backend_errors_and_translated_request_messages(): void
    {
        $xpath = $this->form('create', null, [
            'shop_name' => ['请填写店铺名称。'],
            'email' => ['邮箱格式不正确。', '<script>unsafe()</script>'],
        ]);
        self::assertSame(3, $xpath->query('//*[@data-store-validation-summary]//li')->length);
        self::assertSame(1, $xpath->query('//form[@novalidate]')->length);
        $settings = json_decode($xpath->evaluate('string(//script[@data-store-validation-config])'), true);
        self::assertSame('请修正以下填写内容后再保存：', $settings['title']);
        foreach (['network', 'session', 'permission', 'server', 'timeout', 'unexpected'] as $key) {
            self::assertNotEmpty($settings[$key]);
            self::assertStringNotContainsString('assistant.domain_stores.', $settings[$key]);
        }
        self::assertSame(0, $xpath->query('//*[@data-store-validation-summary]//script')->length);
    }

    public function test_backend_errors_use_readable_field_labels(): void
    {
        $controller = (new \ReflectionClass(DomainStoreController::class))->newInstanceWithoutConstructor();
        try {
            (new \ReflectionMethod($controller, 'validatedData'))->invoke(
                $controller, \Illuminate\Http\Request::create('/', 'POST', []), null,
            );
            self::fail('An empty create request must fail validation.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            self::assertArrayNotHasKey('domain_check_status', $error->errors());
            self::assertStringContainsString('域名到期时间', $error->errors()['domain_expires_at'][0]);
            self::assertStringContainsString('建站系统', $error->errors()['site_builder'][0]);
            self::assertStringNotContainsString('domain_expires_at', $error->errors()['domain_expires_at'][0]);
        }
    }
}
