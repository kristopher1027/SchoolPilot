<?php

namespace App\\Providers;

use Illuminate\\Support\\Facades\\Route;
use Illuminate\\Support\\ServiceProvider;

class PlatformAdminBootstrapServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')
            ->group(base_path('routes/platform-bootstrap.php'));
    }
}
