<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // No Vite::prefetch(): after every page load it downloads the code of every page, admin
        // pages included, and the admin's 3 MB HEIC photo converter with them, about 3.2 MB in all.
        // On a weak signal that kept the connection busy for well over ten seconds, slowing the
        // visitor's next click or reload. Links fetch the page they lead to on hover or touch
        // instead (Components/Site/PrefetchLink.jsx and app.jsx).

        // The 80 mm print slips: the venue's details, local time and rupees without decimals.
        // A composer, because a child view's sections render before its layout's own @php code.
        // The A4 PDFs share them, with dollars to two decimals.
        View::composer(['pos.print.*', 'pos.pdf.*'], fn ($view) => $view->with([
            'settings' => Setting::forFrontend(),
            'tz' => 'Asia/Colombo',
            'lkr' => fn ($amount) => number_format((int) $amount),
            'usd' => fn ($amount) => number_format((float) $amount, 2),
        ]));
    }
}
