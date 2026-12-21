<?php

namespace App\Portals\Logistics\Http\Controllers;

use App\Models\LogisticsCreditCardRefund;

class ApplePayAnalysisController extends CreditCardAnalysisController
{
    protected const PAYMENT_TYPE = LogisticsCreditCardRefund::APPLE_PAY;
    protected const ROUTE_PREFIX = 'logistics.apple-pay-analysis';
    protected const TITLE_KEY = 'credit_card_analysis.apple_pay';
}
