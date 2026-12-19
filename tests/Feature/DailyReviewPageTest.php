<?php

namespace Tests\Feature;

use App\Models\DailyAccountOpening;
use App\Models\DailyAccountStoreTransfer;
use App\Models\DailyAdvertisingAccountAuthorization;
use App\Models\DailyPurchaseRenewal;
use App\Models\DailyStoreLaunch;
use App\Models\DailyShoplineRenewal;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class DailyReviewPageTest extends TestCase
{
    public function test_shared_review_template_renders_actions_for_each_submission_type(): void
    {
        $pages = [
            'opening' => [DailyAccountOpening::class, 'account-openings'],
            'launch' => [DailyStoreLaunch::class, 'store-launches'],
            'shopline' => [DailyShoplineRenewal::class, 'shopline-renewals'],
            'purchase' => [DailyPurchaseRenewal::class, 'purchase-renewals'],
            'auth' => [DailyAdvertisingAccountAuthorization::class, 'advertising-account-authorizations'],
            'transfer' => [DailyAccountStoreTransfer::class, 'account-store-transfers'],
        ];

        foreach ($pages as $kind => [$model, $route]) {
            $items = [];
            foreach (['pending', 'processing', 'processed', 'rejected'] as $index => $status) {
                $items[] = (new $model)->forceFill([
                    'id' => $index + 1, 'status' => $status, 'operator_name' => 'review-user',
                    'created_at' => now(), 'comments_count' => 0,
                ])->setRelation('latestComment', null);
            }

            $html = view('portals.assistant.daily-submissions.partials.review-page', [
                'kind' => $kind, 'reviewRoute' => 'assistant.daily-submissions.'.$route,
                'submissions' => new LengthAwarePaginator($items, 4, 20),
                'icon' => 'list', 'subtitle' => '', 'filters' => [], 'errors' => new ViewErrorBag(),
            ])->render();

            $this->assertStringNotContainsString('@php', $html);
            $this->assertSame(4, substr_count($html, '<strong>review-user</strong>'));
            $this->assertSame(2, substr_count($html, 'class="daily-response-form"'));
            $this->assertSame(in_array($kind, ['opening', 'launch'], true) ? 3 : 0, substr_count($html, 'data-discussion='));
        }
    }
}
