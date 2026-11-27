<?php

namespace Statamic\FormsPro\Http\Controllers\CP;

use Statamic\Exceptions\NotFoundHttpException;
use Statamic\FormsPro\Payments\PaymentStatus;
use Statamic\FormsPro\Payments\Stripe\Stripe;
use Statamic\Http\Controllers\CP\CpController;
use Stripe\StripeClient;

class RefundStripePaymentController extends CpController
{
    public function __invoke($form, string $submission, StripeClient $stripe)
    {
        throw_unless($submission = $form->submission($submission), NotFoundHttpException::class);

        $this->authorize('delete', $submission);

        $field = Stripe::field($form)?->handle();
        $payment = $field ? $submission->get($field) : null;

        throw_unless(($payment['status'] ?? null) === PaymentStatus::Paid->value, NotFoundHttpException::class);

        $stripe->refunds->create(
            ['payment_intent' => $payment['intent']],
            ['idempotency_key' => "forms-pro-refund-{$payment['intent']}"],
        );

        $submission->set($field, $payment = [
            ...$payment,
            'status' => PaymentStatus::Refunded->value,
            'refunded_at' => now()->timestamp,
        ]);

        $submission->saveQuietly();

        return $payment;
    }
}
