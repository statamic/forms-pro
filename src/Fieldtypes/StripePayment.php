<?php

namespace Statamic\FormsPro\Fieldtypes;

use Illuminate\Support\Str;
use Statamic\Contracts\Forms\Form;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades;
use Statamic\Facades\Dictionary;
use Statamic\Facades\User;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Values;
use Statamic\Forms\Logic\RuleEvaluator;
use Statamic\Forms\SubmissionMentions;
use Statamic\FormsPro\Payments\Stripe\Stripe;
use Statamic\Support\Arr;

class StripePayment extends Fieldtype
{
    protected $selectable = false;

    protected $defaultable = false;

    protected $icon = 'credit-card';

    /**
     * The payment is set by Forms Pro once it's been started. Anything the browser posts is ignored.
     */
    public function process($data)
    {
        return null;
    }

    public function preProcess($data)
    {
        return $data;
    }

    public function preProcessIndex($data)
    {
        if (! $data) {
            return null;
        }

        return [
            'amount' => $this->formatAmount($data['amount'], $data['currency']),
            'status' => $data['status'],
        ];
    }

    public function augment($value)
    {
        if (! $value) {
            return null;
        }

        return new Values([
            ...$value,
            'formatted_amount' => $this->formatAmount($value['amount'], $value['currency']),
        ]);
    }

    public function preload(): array
    {
        $value = $this->field()?->value();
        $form = $this->form();
        $submission = request()->route('submission');

        return [
            'stripe' => $this->frontEndConfig(),
            'formatted_amount' => $value ? $this->formatAmount($value['amount'], $value['currency']) : null,
            'dashboard_url' => isset($value['intent']) ? Stripe::dashboardUrl($value['intent']) : null,
            'refund_url' => $form && is_string($submission) && User::current()?->can('deleteSubmissions', $form)
                ? cp_route('forms-pro.payments.stripe.refund', ['form' => $form->handle(), 'submission' => $submission])
                : null,
        ];
    }

    public function extraRenderableFieldData(): array
    {
        return [
            'stripe' => json_encode($this->frontEndConfig()),
            'payments_js_url' => route('statamic.forms-pro.payments.script', ['v' => static::scriptVersion()]),
        ];
    }

    public function hasJsDriverDataBinding(): bool
    {
        return false;
    }

    private function frontEndConfig(): array
    {
        return [
            'key' => Stripe::publishableKey(),
            'currency' => $this->currency(),
            'decimals' => $this->decimals(),
            'amount' => $this->config('amount_type') === 'field' ? null : $this->toMinorUnits($this->config('amount')),
            'amount_field' => $this->config('amount_type') === 'field' ? $this->config('amount_field') : null,
            'excluded_payment_method_types' => Stripe::EXCLUDED_PAYMENT_METHOD_TYPES,
            'confirm_path' => parse_url(route('statamic.forms-pro.payments.stripe.confirm', ['form' => '-', 'submission' => '-']), PHP_URL_PATH),
        ];
    }

    private static function scriptVersion(): ?string
    {
        $path = __DIR__.'/../../resources/dist/frontend/forms-pro-payments.js';

        return file_exists($path) ? substr(md5_file($path), 0, 8) : null;
    }

    /**
     * Works out the amount from the submission's data, never from what the browser says.
     */
    public function amount(Submission $submission): int
    {
        $amount = $this->config('amount_type') === 'field'
            ? $submission->get($this->config('amount_field'))
            : $this->config('amount');

        return max(0, $this->toMinorUnits($amount));
    }

    /**
     * Core only checks field conditions in the browser, so they're checked again here,
     * using the same operators as page rules. Custom conditions can't be checked on
     * the server, so a field that uses them is treated as visible.
     */
    public function isVisible(Submission $submission): bool
    {
        $data = $submission->data()->all();

        return collect($this->field()->conditions())->every(function (array $conditions, string $type) use ($data): bool {
            $conditions = collect($conditions)->map(fn ($condition, $field) => $this->toRuleCondition($field, $condition));

            if ($conditions->contains(fn (array $condition): bool => $condition['operator'] === 'custom')) {
                return true;
            }

            $evaluator = new RuleEvaluator;

            $passes = Str::endsWith($type, '_any')
                ? $conditions->contains(fn (array $condition): bool => $evaluator->passes([$condition], $data))
                : $evaluator->passes($conditions->values()->all(), $data);

            return Str::startsWith($type, ['unless', 'hide_when']) ? ! $passes : $passes;
        });
    }

    private function toRuleCondition(string $field, mixed $condition): array
    {
        $field = Str::after(Str::after($field, '$root.'), 'root.');
        [$operator, $value] = array_pad(explode(' ', trim((string) $condition), 2), 2, null);

        $operators = ['equals', 'not', 'is', 'isnt', 'contains', 'contains_any', 'includes', 'includes_any', '==', '!=', '===', '!==', '>', '>=', '<', '<=', 'custom'];

        return in_array($operator, $operators, true)
            ? ['field' => $field, 'operator' => $operator, 'value' => $value]
            : ['field' => $field, 'operator' => 'equals', 'value' => trim((string) $condition)];
    }

    public function description(Submission $submission): ?string
    {
        if (! $description = $this->config('description')) {
            return null;
        }

        return trim(SubmissionMentions::replace($submission, $description)) ?: null;
    }

    public function receiptEmail(Submission $submission): ?string
    {
        $email = $this->config('email_field') ? $submission->get($this->config('email_field')) : null;

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public function currency(): string
    {
        return Str::lower((string) $this->config('currency', 'USD'));
    }

    private function decimals(?string $currency = null): int
    {
        $currency = Str::upper($currency ?? $this->currency());

        return (int) Arr::get(Dictionary::find('currencies')?->get($currency)?->extra() ?? [], 'decimals', 2);
    }

    private function toMinorUnits(mixed $amount): int
    {
        return is_numeric($amount) ? (int) round($amount * (10 ** $this->decimals())) : 0;
    }

    private function formatAmount(int $amount, string $currency): string
    {
        $extra = Dictionary::find('currencies')?->get(Str::upper($currency))?->extra() ?? [];
        $decimals = (int) Arr::get($extra, 'decimals', 2);
        $symbol = Arr::get($extra, 'symbol', Str::upper($currency).' ');

        return $symbol.number_format($amount / (10 ** $decimals), $decimals);
    }

    private function form(): ?Form
    {
        $form = request()->route('form');

        return $form instanceof Form ? $form : Facades\Form::find($form);
    }
}
