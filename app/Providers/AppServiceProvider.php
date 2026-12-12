<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Category;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;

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
        // Akses lewat ngrok (HTTPS): paksa semua URL aset/route memakai https agar CSS tidak diblokir.
        if (! app()->runningInConsole() && str_contains(request()->getHost(), 'ngrok')) {
            URL::forceScheme('https');
        }

        \Illuminate\Support\Facades\View::composer('layouts.app', function (View $view): void {
            $view->with([
                'navCategories' => Category::where('is_active', true)->orderBy('id')->get(),
                'footerBranches' => Branch::where('is_active', true)->orderBy('id')->get(),
            ]);
        });
    }
}