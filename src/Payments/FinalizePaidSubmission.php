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

            $submission->set($field, [
                ...$submission->get($field, []),
                ...$payment,
                'status' => PaymentStatus::Paid->value,
            ]);

            if (! $form->store()) {
                Cache::put(static::destinationKey($id), Destination::of($submission)->toArray(), now()->addDay());
            }

            $submission->finalize();

            return $submission;
        });
    }

    public static function destinationOfDeletedSubmission(string $id): ?Destination
    {
        $destination = Cache::get(static::destinationKey($id));

        return $destination ? Destination::fromArray($destination) : null;
    }

    private static function destinationKey(string $id): string
    {
        return "forms-pro.payments.{$id}.destination";
    }
}
