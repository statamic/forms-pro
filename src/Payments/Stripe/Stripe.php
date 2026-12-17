<?php

namespace Statamic\FormsPro\Payments\Stripe;

use Statamic\Contracts\Forms\Form;
use Statamic\Fields\Field;
use Statamic\FormsPro\Fieldtypes\StripePayment;
use Stripe\StripeClient;

class Stripe
{
    /**
     * These payment methods take days to clear (eg. bank debits and vouchers), or can't
     * be used when the payment details are collected before the PaymentIntent exists.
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
        return class_exists(StripeClient::class)
            && filled(static::publishableKey())
            && filled(static::secretKey());
    }

    public static function publishableKey(): ?string
    {
        return config('statamic.forms-pro.payments.stripe.key');
    }

    public static function secretKey(): ?string
    {
        return config('statamic.forms-pro.payments.stripe.secret');
    }

    public static function webhookSecret(): ?string
    {
        return config('statamic.forms-pro.payments.stripe.webhook_secret');
    }

    public static function client(): StripeClient
    {
        return new StripeClient(['api_key' => static::secretKey()]);
    }

    public static function refund(string $paymentIntent): void
    {
        static::client()->refunds->create(
            ['payment_intent' => $paymentIntent],
            ['idempotency_key' => "forms-pro-refund-{$paymentIntent}"],
        );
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
