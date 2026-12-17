<?php

namespace Statamic\FormsPro\Http\Controllers\Payments;

use Illuminate\Http\Request;
use Statamic\Contracts\Forms\Form as FormContract;
use Statamic\Contracts\Forms\Submission;
use Statamic\Exceptions\NotFoundHttpException;
use Statamic\Facades\Form;
use Statamic\FormsPro\Payments\FinalizePaidSubmission;
use Statamic\FormsPro\Payments\PaymentAmountMismatchException;
use Statamic\FormsPro\Payments\PaymentRedirects;
use Statamic\FormsPro\Payments\PaymentStatus;
use Statamic\FormsPro\Payments\PendingPayment;
use Statamic\FormsPro\Payments\Stripe\Stripe;
use Statamic\Http\Controllers\Controller;
use Stripe\PaymentIntent;

use function Statamic\trans as __;

class StripePaymentReturnController extends Controller
{
    private const array STRIPE_QUERY = ['payment_intent', 'payment_intent_client_secret', 'redirect_status'];

    public function __invoke(Request $request, $form, string $submission, FinalizePaidSubmission $finalize)
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(self::STRIPE_QUERY), 403);

        throw_unless($form = $form instanceof FormContract ? $form : Form::find($form), NotFoundHttpException::class);

        $id = $submission;

        if (! $submission = $form->submission($id)) {
            throw_unless($redirects = PaymentRedirects::cached($id), NotFoundHttpException::class);

            PendingPayment::forget($form);

            return $redirects->succeeded();
        }

        $redirects = PaymentRedirects::of($submission);

        if (! $submission->isPartial()) {
            PendingPayment::forget($form);

            return $redirects->succeeded($submission);
        }

        $field = Stripe::field($form);
        $payment = $submission->get($field->handle());

        $paymentIntent = Stripe::client()->paymentIntents->retrieve($payment['intent'], ['expand' => ['payment_method']]);

        throw_unless($paymentIntent->metadata['submission_id'] === $submission->id(), NotFoundHttpException::class);

        if ($paymentIntent->status === PaymentIntent::STATUS_SUCCEEDED) {
            try {
                $submission = $finalize->handle($form, $submission->id(), $field->handle(), [
                    'amount' => $paymentIntent->amount,
                    'currency' => $paymentIntent->currency,
                    'method' => $paymentIntent->payment_method?->type,
                ]);
            } catch (PaymentAmountMismatchException) {
                Stripe::refund($paymentIntent->id);

                return $redirects->failed($field->handle(), __('forms-pro::messages.payment_amount_changed'));
            }

            PendingPayment::forget($form);

            return $redirects->succeeded($submission);
        }

        if ($paymentIntent->status === PaymentIntent::STATUS_PROCESSING) {
            PendingPayment::forget($form);

            return $redirects->processing();
        }

        $this->markAsFailed($submission, $field->handle());

        $error = $paymentIntent->last_payment_error;

        return $redirects->failed(
            $field->handle(),
            $error?->type === 'card_error' && $error->payment_method?->type === 'card'
                ? $error->message
                : __('forms-pro::messages.payment_not_completed'),
        );
    }

    private function markAsFailed(Submission $submission, string $field): void
    {
        $submission->set($field, [...$submission->get($field), 'status' => PaymentStatus::Failed->value]);

        $submission->saveQuietly();
    }
}
