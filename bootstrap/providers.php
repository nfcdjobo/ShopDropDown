<?php

use App\Providers\AppServiceProvider;
use App\Providers\BanniereServiceProvider;
use App\Providers\PaymentServiceProvider;
use App\Providers\VisitorTrackingServiceProvider;

return [
    AppServiceProvider::class,
    BanniereServiceProvider::class,
    VisitorTrackingServiceProvider::class,
    PaymentServiceProvider::class,
];
