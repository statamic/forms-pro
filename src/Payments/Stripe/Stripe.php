<?php

namespace Statamic\FormsPro\Payments\Stripe;

use Statamic\Contracts\Forms\Form;
use Statamic\Fields\Field;
use Statamic\FormsPro\Fieldtypes\StripePayment;

class Stripe
{
    /**
     * Methods that take days to clear (bank debits and vouchers), and methods that
     * can't be used when the payment details are collected before the PaymentIntent.
     */
    public const array EXCLUDED_PAYMENT_METHOD_TYPES = [
        'acss_debit',
        'au_becs_debit',
        'bacs_debit',
        'blik',
        'boleto',
        'customer_balance',
        'konbini',
        'multibanco',
        'nz_bank_account',
        'oxxo',
        'sepa_debit',
        'us_bank_account',
    ];

    public static function configured(): bool
    {
        return filled(static::publishableKey()) && filled(config('statamic.forms-pro.payments.stripe.secret'));
    }

    public static function publishableKey(): ?string
    {
        return config('statamic.forms-pro.payments.stripe.key');
    }

    public static function field(Form $form): ?Field
    {
        return $form->blueprint()->fields()->all()
            ->first(fn (Field $field): bool => $field->fieldtype() instanceof StripePayment);
    }

    public static function dashboardUrl(string $paymentIntent): string
    {
        $mode = str_starts_with((string) static::publishableKey(), 'pk_test_') ? 'test/' : '';

        return "https://dashboard.stripe.com/{$mode}payments/{$paymentIntent}";
    }
}
