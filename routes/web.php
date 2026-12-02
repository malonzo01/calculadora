<?php

use App\Http\Controllers\CpanelSetupController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Volt\Volt;

Volt::route('/', 'calculadora')->name('calculadora.home');
Route::redirect('/calculadora', '/', 301)->name('calculadora');

Route::view('/politicas-de-privacidad', 'politicas-privacidad')->name('politicas.privacidad');
Route::redirect('/privacidad', '/politicas-de-privacidad', 301)->name('privacidad');

Route::match(['get', 'post'], '/_cpanel-setup', [CpanelSetupController::class, 'handle'])
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
    ])
    ->name('cpanel.setup');
