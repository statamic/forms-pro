<?php

namespace Statamic\FormsPro\Http\Controllers\Payments;

use Illuminate\Http\Request;
use Statamic\Contracts\Forms\Form as FormContract;
use Statamic\Contracts\Forms\Submission;
use Statamic\Exceptions\NotFoundHttpException;
use Statamic\Facades\Form;
use Statamic\FormsPro\Payments\Destination;
use Statamic\FormsPro\Payments\FinalizePaidSubmission;
use Statamic\FormsPro\Payments\HeldSubmission;
use Statamic\FormsPro\Payments\PaymentStatus;
use Statamic\FormsPro\Payments\Stripe\Stripe;
use Statamic\Http\Controllers\Controller;
use Stripe\PaymentIntent;
use Stripe\StripeClient;

use function Statamic\trans as __;

/**
 * Every payment finishes here, whether it was confirmed on the page or the
 * visitor was sent off to their bank, PayPal and so on, and then came back.
 */
class StripePaymentReturnController extends Controller
{
    /**
     * Stripe adds these to the return URL when it sends the visitor back from their bank.
     */
    private const array STRIPE_QUERY = ['payment_intent', 'payment_intent_client_secret', 'redirect_status'];

    public function __invoke(Request $request, $form, string $submission, StripeClient $stripe, FinalizePaidSubmission $finalize)
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(self::STRIPE_QUERY), 403);

        throw_unless($form = $form instanceof FormContract ? $form : Form::find($form), NotFoundHttpException::class);

        $id = $submission;

        if (! $submission = $form->submission($id)) {
            throw_unless($destination = FinalizePaidSubmission::destinationOfDeletedSubmission($id), NotFoundHttpException::class);

            HeldSubmission::forget($form);

            return $destination->succeeded();
        }

        $destination = Destination::of($submission);

        if (! $submission->isPartial()) {
            HeldSubmission::forget($form);

            return $destination->succeeded($submission);
        }

        $field = Stripe::field($form);
        $payment = $submission->get($field->handle());

        $paymentIntent = $stripe->paymentIntents->retrieve($payment['intent'], ['expand' => ['payment_method']]);

        throw_unless($paymentIntent->metadata['submission_id'] === $submission->id(), NotFoundHttpException::class);

        if ($paymentIntent->status === PaymentIntent::STATUS_SUCCEEDED) {
            $submission = $finalize->handle($form, $submission->id(), $field->handle(), [
                'method' => $paymentIntent->payment_method?->type,
            ]);

            HeldSubmission::forget($form);

            return $destination->succeeded($submission);
        }

        if ($paymentIntent->status === PaymentIntent::STATUS_PROCESSING) {
            HeldSubmission::forget($form);

            return $destination->processing();
        }

        $this->markAsFailed($submission, $field->handle());

        // Only card errors are written for customers. Others, like a failed bank redirect, are for developers.
        $error = $paymentIntent->last_payment_error;

        return $destination->failed(
            $field->handle(),
            $error?->type === 'card_error' ? $error->message : __('forms-pro::messages.payment_not_completed'),
        );
    }

    private function markAsFailed(Submission $submission, string $field): void
    {
        $submission->set($field, [...$submission->get($field), 'status' => PaymentStatus::Failed->value]);

        $submission->saveQuietly();
    }
}
