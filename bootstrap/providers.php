<?php

use App\Providers\AppServiceProvider;
use App\Providers\ReportingServiceProvider;
use App\Providers\WebsiteExecutionServiceProvider;

return [
    AppServiceProvider::class,
    WebsiteExecutionServiceProvider::class,
    ReportingServiceProvider::class,   // Module 12
];
