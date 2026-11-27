<?php

namespace Statamic\FormsPro\Http\Controllers\Payments;

use Illuminate\Support\Facades\URL;
use Statamic\Contracts\Forms\Form as FormContract;
use Statamic\Exceptions\NotFoundHttpException;
use Statamic\Facades\Form;
use Statamic\FormsPro\Payments\PendingPayment;
use Statamic\FormsPro\Payments\Stripe\Stripe;
use Statamic\Http\Controllers\Controller;
use Stripe\StripeClient;

class ConfirmStripePaymentController extends Controller
{
    public function __invoke($form, string $submission, StripeClient $stripe)
    {
        throw_unless($form = $form instanceof FormContract ? $form : Form::find($form), NotFoundHttpException::class);
        throw_unless($submission = $form->submission($submission), NotFoundHttpException::class);
        throw_unless($submission->isPartial(), NotFoundHttpException::class);
        throw_unless($field = Stripe::field($form), NotFoundHttpException::class);

        $paymentIntent = $stripe->paymentIntents->retrieve($submission->get($field->handle())['intent']);

        PendingPayment::resume($submission);

        return [
            'client_secret' => $paymentIntent->client_secret,
            'return_url' => URL::temporarySignedRoute('statamic.forms-pro.payments.stripe.return', now()->addDay(), [
                'form' => $form->handle(),
                'submission' => $submission->id(),
            ]),
        ];
    }
}
