<?php

use Illuminate\Support\Facades\Route;
use Statamic\FormsPro\Http\Controllers\CP\RefundStripePaymentController;

Route::post('forms-pro/forms/{form}/submissions/{submission}/stripe-refund', RefundStripePaymentController::class)
    ->name('forms-pro.payments.stripe.refund');
