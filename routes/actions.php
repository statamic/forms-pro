<?php

use Illuminate\Support\Facades\Route;
use Statamic\FormsPro\Http\Controllers\Payments\ConfirmStripePaymentController;
use Statamic\FormsPro\Http\Controllers\Payments\PaymentsScriptController;
use Statamic\FormsPro\Http\Controllers\Payments\StripePaymentReturnController;
use Statamic\FormsPro\Http\Controllers\Payments\StripeWebhookController;

Route::name('forms-pro.payments.')->prefix('payments')->group(function () {
    Route::get('payments.js', PaymentsScriptController::class)->name('script');

    Route::prefix('stripe')->name('stripe.')->group(function () {
        Route::get('{form}/{submission}/confirm', ConfirmStripePaymentController::class)->middleware('signed')->name('confirm');
        Route::get('{form}/{submission}/return', StripePaymentReturnController::class)->name('return');

        Route::post('webhook', StripeWebhookController::class)
            ->withoutMiddleware([
                'Illuminate\Foundation\Http\Middleware\PreventRequestForgery',
                'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken',
                'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken',
                'App\Http\Middleware\VerifyCsrfToken',
            ])
            ->name('webhook');
    });
});
