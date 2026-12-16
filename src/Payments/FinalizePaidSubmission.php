<?php

namespace Statamic\FormsPro\Payments;

use Illuminate\Support\Facades\Cache;
use Statamic\Contracts\Forms\Form;
use Statamic\Contracts\Forms\Submission;

class FinalizePaidSubmission
{
    public function handle(Form $form, string $id, string $field, array $payment): ?Submission
    {
        return Cache::lock("forms-pro.payments.{$id}", 30)->block(10, function () use ($form, $id, $field, $payment) {
            $submission = $form->submission($id);

            if (! $submission?->isPartial()) {
                return $submission;
            }

            if (! $this->paidInFull($submission, $field, $payment)) {
                $submission->set($field, [...$submission->get($field, []), 'status' => PaymentStatus::Failed->value]);
                $submission->saveQuietly();

                throw new PaymentAmountMismatchException;
            }

            $submission->set($field, [
                ...$submission->get($field, []),
                ...$payment,
                'status' => PaymentStatus::Paid->value,
            ]);

            if (! $form->store()) {
                PaymentRedirects::of($submission)->cache($id);
            }

            $submission->finalize();

            return $submission;
        });
    }

    private function paidInFull(Submission $submission, string $field, array $payment): bool
    {
        $fieldtype = $submission->form()->blueprint()->field($field)->fieldtype();

        $amountOwed = $fieldtype->isVisible($submission) ? $fieldtype->amount($submission) : 0;

        return $payment['amount'] === $amountOwed
            && $payment['currency'] === $fieldtype->currency();
    }
}
