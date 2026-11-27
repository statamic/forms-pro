<?php

namespace Statamic\FormsPro\Payments\Stripe;

use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Statamic\Contracts\Forms\Submission;
use Statamic\Events\SubmissionFinalizing;
use Statamic\FormsPro\Payments\Destination;
use Statamic\FormsPro\Payments\HeldSubmission;
use Statamic\FormsPro\Payments\PaymentStatus;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

use function Statamic\trans as __;

/**
 * Holds a submission as a partial until its payment succeeds, so that
 * emails and connections only run once the visitor has paid.
 */
class HoldSubmissionForPayment
{
    public function __construct(private StripeClient $stripe) {}

    public function handle(SubmissionFinalizing $event)
    {
        $submission = $event->submission;

        if (! Stripe::configured() || ! $field = Stripe::field($submission->form())) {
            return null;
        }

        $fieldtype = $field->fieldtype();

        if (! $fieldtype->isVisible($submission) || ! $amount = $fieldtype->amount($submission)) {
            return null;
        }

        $attempt = $this->cancelPreviousPayment($submission);

        try {
            $paymentIntent = $this->stripe->paymentIntents->create(array_filter([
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

        Destination::record($submission);

        HeldSubmission::remember($submission, $paymentIntent->id, $attempt);

        return redirect(URL::temporarySignedRoute('statamic.forms-pro.payments.stripe.confirm', now()->addHour(), [
            'form' => $submission->form()->handle(),
            'submission' => $submission->id(),
        ]));
    }

    /**
     * Resubmitting the form after a declined payment starts a new payment, so the
     * previous one is cancelled and can't be completed later in another tab.
     */
    private function cancelPreviousPayment(Submission $submission): int
    {
        if (! $previous = HeldSubmission::previous($submission->form())) {
            return 1;
        }

        rescue(fn () => $this->stripe->paymentIntents->cancel($previous['payment']), report: false);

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
