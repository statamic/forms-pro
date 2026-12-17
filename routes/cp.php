<?php

use Illuminate\Support\Facades\Route;
use Statamic\FormsPro\Http\Controllers\CP\RefundStripePaymentController;

Route::prefix('forms-pro/forms/{form}/submissions/{submission}')->group(function () {
    Route::post('stripe-refund', RefundStripePaymentController::class)->name('forms-pro.payments.stripe.refund');
});
