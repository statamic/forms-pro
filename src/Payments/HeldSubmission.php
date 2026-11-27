<?php

namespace Statamic\FormsPro\Payments;

use Statamic\Contracts\Forms\Form;
use Statamic\Contracts\Forms\Submission;

/**
 * Keeps track of the submission held for payment in the visitor's session,
 * so a retry can cancel the previous payment and the form can be refilled.
 */
class HeldSubmission
{
    public static function remember(Submission $submission, string $payment, int $attempt): void
    {
        session()->put(static::key($submission->form()), [
            'submission' => $submission->id(),
            'payment' => $payment,
            'attempt' => $attempt,
        ]);
    }

    public static function previous(Form $form): ?array
    {
        return session()->get(static::key($form));
    }

    /**
     * Makes the held submission the form's partial submission, so the form is
     * refilled with the visitor's answers and a multi-page form can resume it.
     */
    public static function resume(Submission $submission): void
    {
        session()->put("form.{$submission->form()->handle()}.partial_submission", $submission->id());
    }

    public static function forget(Form $form): void
    {
        session()->forget(static::key($form));
        session()->forget("form.{$form->handle()}.partial_submission");
    }

    private static function key(Form $form): string
    {
        return "forms-pro.payments.{$form->handle()}";
    }
}
