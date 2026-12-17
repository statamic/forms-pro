<?php

namespace Statamic\FormsPro\FormFieldtypes;

use Statamic\Contracts\Forms\Form;
use Statamic\Forms\Fields\FormFieldtype;
use Statamic\Forms\SubmissionMentions;
use Statamic\FormsPro\Payments\Stripe\Stripe;
use Statamic\Support\Arr;

use function Statamic\trans as __;

class StripePayment extends FormFieldtype
{
    protected static $title = 'Stripe Payment';

    protected static $fieldtype = 'stripe_payment';

    protected $description = 'Takes a payment with Stripe when the form is submitted.';

    protected $icon = 'credit-card';

    protected $categories = ['payment'];

    protected $keywords = ['stripe', 'payment', 'checkout', 'money', 'card'];

    public function isSelectable(): bool
    {
        return Stripe::configured() && parent::isSelectable();
    }

    protected function configFieldItems(): array
    {
        $form = request()->route('form');
        $form = $form instanceof Form ? $form : null;

        return [
            'amount_type' => [
                'display' => __('forms-pro::fieldtypes.stripe_payment.config.amount_type'),
                'type' => 'button_group',
                'options' => [
                    'fixed' => __('forms-pro::fieldtypes.stripe_payment.config.amount_type_fixed'),
                    'field' => __('forms-pro::fieldtypes.stripe_payment.config.amount_type_field'),
                ],
                'default' => 'fixed',
            ],
            'amount' => [
                'display' => __('forms-pro::fieldtypes.stripe_payment.config.amount'),
                'type' => 'float',
                'validate' => ['nullable', 'required_if:amount_type,fixed', 'gt:0'],
                'if' => ['amount_type' => 'fixed'],
                'width' => 50,
            ],
            'amount_field' => [
                'display' => __('forms-pro::fieldtypes.stripe_payment.config.amount_field'),
                'instructions' => __('forms-pro::fieldtypes.stripe_payment.config.amount_field_instructions'),
                'type' => 'form_fields',
                'form' => $form?->handle(),
                'categories' => ['number'],
                'max_items' => 1,
                'validate' => ['required_if:amount_type,field'],
                'if' => ['amount_type' => 'field'],
                'width' => 50,
            ],
            'currency' => [
                'display' => __('Currency'),
                'type' => 'dictionary',
                'dictionary' => 'currencies',
                'validate' => 'required',
                'max_items' => 1,
                'width' => 50,
            ],
            'description' => [
                'display' => __('forms-pro::fieldtypes.stripe_payment.config.description'),
                'instructions' => __('forms-pro::fieldtypes.stripe_payment.config.description_instructions'),
                'type' => 'autocomplete_editor',
                'markdown' => false,
                'options' => $form ? SubmissionMentions::options($form) : [],
            ],
            'email_field' => [
                'display' => __('forms-pro::fieldtypes.stripe_payment.config.email_field'),
                'instructions' => __('forms-pro::fieldtypes.stripe_payment.config.email_field_instructions'),
                'type' => 'form_fields',
                'form' => $form?->handle(),
                'categories' => ['contact'],
                'max_items' => 1,
                'width' => 50,
            ],
        ];
    }

    public function toFieldArray(): array
    {
        return [
            'type' => 'stripe_payment',
            'listable' => true,
            ...Arr::except($this->config(), ['type']),
        ];
    }

    public function example(): ?array
    {
        return [
            'config' => [
                'display' => 'Payment',
                'amount' => 25,
                'currency' => 'USD',
            ],
            'value' => [
                'provider' => 'stripe',
                'intent' => 'pi_example',
                'amount' => 2500,
                'currency' => 'usd',
                'status' => 'paid',
                'method' => 'card',
            ],
        ];
    }

    public function view(): string
    {
        $language = config('statamic.templates.language', 'antlers');

        $views = [
            'forms-pro::forms.fields.stripe_payment',
            "forms-pro::forms.{$language}.fields.stripe_payment",
        ];

        return collect($views)->first(fn (string $view): bool => view()->exists($view))
            ?? parent::view();
    }
}
