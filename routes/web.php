<?php

use App\Http\Controllers\LeadController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::controller(SiteController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/about', 'about')->name('about');
    Route::get('/services', 'services')->name('services');
    Route::get('/services/{service}', 'service')->name('services.show');
    Route::get('/work', 'work')->name('work');
    Route::get('/work/{project}', 'project')->name('work.show');
    Route::get('/blog', 'blog')->name('blog');
    Route::get('/blog/{post}', 'post')->name('blog.show');
    Route::get('/faq', 'faq')->name('faq');
    Route::get('/team', 'team')->name('team');
    Route::get('/contact', 'contact')->name('contact');
    Route::get('/lp/{landingPage}', 'landing')->name('landing');
    Route::get('/in/{location}', 'location')->name('location');
    Route::get('/privacy-policy', 'privacy')->name('privacy');
    Route::get('/terms-and-conditions', 'terms')->name('terms');
    Route::get('/thank-you', 'thanks')->name('thanks');
    Route::get('/sitemap.xml', 'sitemap')->name('sitemap');
    Route::get('/robots.txt', 'robots');
});

Route::post('/enquiry', [LeadController::class, 'store'])->middleware('throttle:6,10')->name('lead.store');

// Veenix CRM: demo requests from the veenix.in landing page. Only on crm.veenix.in (see VeenixCrmHost).
Route::domain(config('app.veenix_crm_domain'))->prefix('api/veenix')->name('veenix.api.')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, \App\Http\Middleware\CaptureAttribution::class])
    ->group(function () {
        Route::post('/leads', [\App\Http\Controllers\Veenix\DemoRequestController::class, 'store'])->middleware('throttle:6,10')->name('leads');
        Route::options('/leads', [\App\Http\Controllers\Veenix\DemoRequestController::class, 'preflight'])->name('leads.preflight');
    });

Route::fallback([SiteController::class, 'fallback']);
