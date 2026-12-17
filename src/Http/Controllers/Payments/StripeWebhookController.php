<?php

namespace Statamic\FormsPro\Http\Controllers\Payments;

use Illuminate\Http\Request;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades\Form;
use Statamic\FormsPro\Payments\FinalizePaidSubmission;
use Statamic\FormsPro\Payments\PaymentAmountMismatchException;
use Statamic\FormsPro\Payments\PaymentStatus;
use Statamic\FormsPro\Payments\Stripe\Stripe;
use Statamic\Http\Controllers\Controller;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\PaymentIntent;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function __construct(private FinalizePaidSubmission $finalize) {}

    public function __invoke(Request $request)
    {
        abort_unless(Stripe::configured() && filled(Stripe::webhookSecret()), 404);

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                (string) Stripe::webhookSecret(),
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
        $paymentIntent = Stripe::client()->paymentIntents->retrieve($id, ['expand' => ['payment_method']]);

        if ($paymentIntent->status !== PaymentIntent::STATUS_SUCCEEDED) {
            return;
        }

        if (! $submission = $this->findSubmissionFromPaymentIntent($paymentIntent)) {
            return;
        }

        $form = $submission->form();

        try {
            $this->finalize->handle($form, $submission->id(), Stripe::field($form)->handle(), [
                'amount' => $paymentIntent->amount,
                'currency' => $paymentIntent->currency,
                'method' => $paymentIntent->payment_method?->type,
            ]);
        } catch (PaymentAmountMismatchException) {
            Stripe::refund($paymentIntent->id);
        }
    }

    private function updateStatus(PaymentIntent $paymentIntent, PaymentStatus $status): void
    {
        $submission = $this->findSubmissionFromPaymentIntent($paymentIntent);

        if ($submission?->isPartial()) {
            $this->setPaymentStatus($submission, $status);
        }
    }

    private function refunded($charge): void
    {
        if (! $charge->refunded || ! $charge->payment_intent) {
            return;
        }

        $paymentIntent = Stripe::client()->paymentIntents->retrieve($charge->payment_intent);

        if (! $submission = $this->findSubmissionFromPaymentIntent($paymentIntent)) {
            return;
        }

        $field = Stripe::field($submission->form())->handle();
        $payment = $submission->get($field);

        $submission->set($field, [
            ...$payment,
            'status' => PaymentStatus::Refunded->value,
            'refunded_at' => $payment['refunded_at'] ?? now()->timestamp,
        ]);

        $submission->saveQuietly();
    }

    private function findSubmissionFromPaymentIntent(PaymentIntent $paymentIntent): ?Submission
    {
        $form = Form::find($paymentIntent->metadata['form'] ?? null);
        $submission = $form?->submission($paymentIntent->metadata['submission_id'] ?? null);
        $field = $form ? Stripe::field($form) : null;

        if (! $submission || ! $field || ($submission->get($field->handle())['intent'] ?? null) !== $paymentIntent->id) {
            return null;
        }

        return $submission;
    }

    private function setPaymentStatus(Submission $submission, PaymentStatus $status): void
    {
        $field = Stripe::field($submission->form())->handle();

        $submission->set($field, [...$submission->get($field), 'status' => $status->value]);

        $submission->saveQuietly();
    }
}
