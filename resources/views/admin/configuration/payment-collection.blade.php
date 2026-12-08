@include('payment-collection.dashboard', [
    'dashboardTitle' => __('payment_collection.title'),
    'endpoint' => route(config('admin.route.prefix').'.configuration.payment-collection'),
    'bindingEndpoint' => route(config('admin.route.prefix').'.configuration.payment-collection.company-bindings'),
])
