<?php

namespace Statamic\FormsPro\Payments;

use Statamic\Contracts\Forms\Form;
use Statamic\Contracts\Forms\Submission;

class PendingPayment
{
    public static function put(Submission $submission, string $payment, int $attempt): void
    {
        session()->put(static::key($submission->form()), [
            'submission' => $submission->id(),
            'payment' => $payment,
            'attempt' => $attempt,
        ]);
    }

    public static function get(Form $form): ?array
    {
        return session()->get(static::key($form));
    }

    public static function setPartialSubmission(Submission $submission): void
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
