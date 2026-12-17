<?php

namespace Statamic\FormsPro\Payments\Stripe;

use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Statamic\Contracts\Forms\Submission;
use Statamic\Events\SubmissionFinalizing;
use Statamic\FormsPro\Payments\PaymentRedirects;
use Statamic\FormsPro\Payments\PaymentStatus;
use Statamic\FormsPro\Payments\PendingPayment;
use Stripe\Exception\ApiErrorException;

use function Statamic\trans as __;

class RequirePayment
{
    public function handle(SubmissionFinalizing $event)
    {
        $submission = $event->submission;

        if (! Stripe::configured() || ! $field = Stripe::field($submission->form())) {
            return null;
        }

        $fieldtype = $field->fieldtype();

        if (! $fieldtype->isVisible($submission)) {
            return null;
        }

        $amount = $fieldtype->amount($submission);

        if ($amount < 0) {
            throw ValidationException::withMessages([
                $field->handle() => __('forms-pro::messages.payment_amount_negative'),
            ]);
        }

        if ($amount === 0) {
            return null;
        }

        $attempt = $this->cancelPreviousPayment($submission);

        try {
            $paymentIntent = Stripe::client()->paymentIntents->create(array_filter([
                'amount' => $amount,
                'currency' => $fieldtype->currency(),
                'automatic_payment_methods' => ['enabled' => true],
                'excluded_payment_method_types' => Stripe::EXCLUDED_PAYMENT_METHOD_TYPES,
                'description' => $fieldtype->description($submission),
                'receipt_email' => $fieldtype->receiptEmail($submission),
                'metadata' => [
                    'submission_id' => $submission->id(),
                    'form' => $submission->form()->handle(),
                    'site' => $submission->site()?->handle(),
                ],
            ]), ['idempotency_key' => "forms-pro-{$submission->id()}-{$attempt}"]);
        } catch (ApiErrorException $e) {
            report($e);

            throw ValidationException::withMessages([
                $field->handle() => __('forms-pro::messages.payment_could_not_be_started'),
            ]);
        }

        $submission->set($field->handle(), [
            'provider' => 'stripe',
            'intent' => $paymentIntent->id,
            'amount' => $amount,
            'currency' => $fieldtype->currency(),
            'status' => PaymentStatus::Pending->value,
            'method' => null,
        ]);

        PaymentRedirects::record($submission);

        PendingPayment::put($submission, $paymentIntent->id, $attempt);

        $confirmUrl = URL::temporarySignedRoute('statamic.forms-pro.payments.stripe.confirm', now()->addHour(), [
            'form' => $submission->form()->handle(),
            'submission' => $submission->id(),
        ]);

        $event->with('payment', ['provider' => 'stripe', 'confirm_url' => $confirmUrl]);

        return redirect($confirmUrl);
    }

    private function cancelPreviousPayment(Submission $submission): int
    {
        if (! $previous = PendingPayment::get($submission->form())) {
            return 1;
        }

        rescue(fn () => Stripe::client()->paymentIntents->cancel($previous['payment']), report: false);

        if ($previous['submission'] === $submission->id()) {
            return $previous['attempt'] + 1;
        }

        if (($abandoned = $submission->form()->submission($previous['submission']))?->isPartial()) {
            $field = Stripe::field($submission->form())->handle();
            $abandoned->set($field, [...$abandoned->get($field, []), 'status' => PaymentStatus::Failed->value])->saveQuietly();
        }

        return 1;
    }
}
