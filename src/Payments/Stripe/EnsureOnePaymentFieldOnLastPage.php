<?php

namespace Statamic\FormsPro\Payments\Stripe;

use Illuminate\Validation\ValidationException;
use Statamic\Events\FormSaving;
use Statamic\Fields\Field;
use Statamic\Fields\Tab;
use Statamic\FormsPro\Fieldtypes\StripePayment;

use function Statamic\trans as __;

/**
 * The payment is taken when the form is finalized, so it has to be the last thing
 * the visitor fills in, and a form can only take one payment.
 */
class EnsureOnePaymentFieldOnLastPage
{
    public function handle(FormSaving $event): void
    {
        $tabs = $event->form->formFields()->toBlueprint()->tabs()->values();

        $paymentFieldCounts = $tabs->map(fn (Tab $tab) => $tab->fields()->all()
            ->filter(fn (Field $field): bool => $field->fieldtype() instanceof StripePayment)
            ->count());

        if ($paymentFieldCounts->sum() > 1) {
            throw ValidationException::withMessages(['pages' => __('forms-pro::messages.payment_field_only_one')]);
        }

        if ($paymentFieldCounts->sum() === 1 && $paymentFieldCounts->last() !== 1) {
            throw ValidationException::withMessages(['pages' => __('forms-pro::messages.payment_field_last_page')]);
        }
    }
}
