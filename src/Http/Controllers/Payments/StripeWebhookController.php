<?php

namespace Statamic\FormsPro\Http\Controllers\Payments;

use Illuminate\Http\Request;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades\Form;
use Statamic\FormsPro\Payments\FinalizePaidSubmission;
use Statamic\FormsPro\Payments\PaymentStatus;
use Statamic\FormsPro\Payments\Stripe\Stripe;
use Statamic\Http\Controllers\Controller;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Backs up the return route, for visitors who pay and then close the tab,
 * and keeps refunds made in the Stripe dashboard in sync.
 */
class StripeWebhookController extends Controller
{
    public function __construct(private StripeClient $stripe, private FinalizePaidSubmission $finalize) {}

    public function __invoke(Request $request)
    {
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                (string) config('statamic.forms-pro.payments.stripe.webhook_secret'),
            );
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return response('', 400);
        }

        match ($event->type) {
            Event::PAYMENT_INTENT_SUCCEEDED => $this->succeeded($event->data->object->id),
            Event::PAYMENT_INTENT_PAYMENT_FAILED => $this->updateStatus($event->data->object, PaymentStatus::Failed),
            Event::PAYMENT_INTENT_PROCESSING => $this->updateStatus($event->data->object, PaymentStatus::Pending),
            Event::CHARGE_REFUNDED => $this->refunded($event->data->object),
            default => null,
        };

        return response('', 200);
    }

    private function succeeded(string $id): void
    {
        $paymentIntent = $this->stripe->paymentIntents->retrieve($id, ['expand' => ['payment_method']]);

        if (! $submission = $this->submissionFor($paymentIntent)) {
            return;
        }

        $form = $submission->form();

        $this->finalize->handle($form, $submission->id(), Stripe::field($form)->handle(), [
            'method' => $paymentIntent->payment_method?->type,
        ]);
    }

    private function updateStatus(PaymentIntent $paymentIntent, PaymentStatus $status): void
    {
        $submission = $this->submissionFor($paymentIntent);

        if ($submission?->isPartial()) {
            $this->setStatus($submission, $status);
        }
    }

    private function refunded($charge): void
    {
        if (! $charge->refunded || ! $charge->payment_intent) {
            return;
        }

        $paymentIntent = $this->stripe->paymentIntents->retrieve($charge->payment_intent);

        if (! $submission = $this->submissionFor($paymentIntent)) {
            return;
        }

        $field = Stripe::field($submission->form())->handle();
        $payment = $submission->get($field);

        // Refunds made in the control panel already have a date, and Stripe confirms them here too.
        $submission->set($field, [
            ...$payment,
            'status' => PaymentStatus::Refunded->value,
            'refunded_at' => $payment['refunded_at'] ?? now()->timestamp,
        ]);

        $submission->saveQuietly();
    }

    /**
     * Payments that weren't started by Forms Pro, or by another site using the same
     * Stripe account, don't have a matching submission and are ignored.
     */
    private function submissionFor(PaymentIntent $paymentIntent): ?Submission
    {
        $form = Form::find($paymentIntent->metadata['form'] ?? null);
        $submission = $form?->submission($paymentIntent->metadata['submission_id'] ?? null);
        $field = $form ? Stripe::field($form) : null;

        if (! $submission || ! $field || ($submission->get($field->handle())['intent'] ?? null) !== $paymentIntent->id) {
            return null;
        }

        return $submission;
    }

    private function setStatus(Submission $submission, PaymentStatus $status): void
    {
        $field = Stripe::field($submission->form())->handle();

        $submission->set($field, [...$submission->get($field), 'status' => $status->value]);

        $submission->saveQuietly();
    }
}
