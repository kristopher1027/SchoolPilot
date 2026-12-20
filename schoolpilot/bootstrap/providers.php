<?php

use App\\Providers\\AppServiceProvider;
use App\\Providers\\PlatformAdminBootstrapServiceProvider;
use App\\Providers\\TenancyServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    PlatformAdminBootstrapServiceProvider::class,
];
