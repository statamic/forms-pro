<?php

namespace Statamic\FormsPro\FormConnectors;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\NestedRules;
use Illuminate\Validation\Rule;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades\Blueprint;
use Statamic\Forms\Connectors\Connector;
use Statamic\FormsPro\Fieldtypes\MailchimpGroupOption;
use Statamic\FormsPro\FormConnectors\Mailchimp\MailchimpClient;
use Statamic\FormsPro\FormConnectors\Mailchimp\MailchimpException;
use Statamic\FormsPro\FormConnectors\Mailchimp\SubscribeToMailchimp;
use Statamic\FormsPro\Http\Controllers\CP\MailchimpGroupsController;
use Statamic\FormsPro\Http\Controllers\CP\MailchimpMarketingPermissionsController;
use Statamic\FormsPro\Http\Controllers\CP\MailchimpMergeFieldsController;
use Statamic\Support\Arr;
use Statamic\Support\VueComponent;

use function Statamic\trans as __;

class Mailchimp extends Connector
{
    public const array DEDICATED_MERGE_TAGS = ['FNAME', 'LNAME'];

    protected $developer = 'Statamic';

    private ?array $audiences = null;

    private ?string $apiError = null;

    public function description(): ?string
    {
        return __('forms-pro::messages.mailchimp_description');
    }

    public function icon(): ?string
    {
        return File::get(__DIR__.'/../../resources/svg/mailchimp.svg');
    }

    public function isConfigured(): bool
    {
        return (bool) config('statamic.forms-pro.connections.mailchimp.api_key');
    }

    protected function job(Submission $submission, array $connection): ?object
    {
        if (! Arr::get($connection, 'list') || ! Arr::get($connection, 'email_field')) {
            return null;
        }

        if (! $submission->get($connection['email_field'])) {
            return null;
        }

        return new SubscribeToMailchimp($submission, $connection);
    }

    public function render(): VueComponent
    {
        return VueComponent::render('mailchimp-connector', [
            ...$this->blueprintProps(),
            'isConfigured' => $this->isConfigured(),
            'apiError' => $this->apiError,
        ]);
    }

    private function audiences(): array
    {
        if ($this->audiences !== null || ! $this->isConfigured()) {
            return $this->audiences ?? [];
        }

        try {
            $mailchimp = app(MailchimpClient::class);

            return $this->audiences = Cache::remember(
                "forms-pro.mailchimp.audiences.{$mailchimp->fingerprint()}",
                now()->addMinutes(5),
                fn () => $mailchimp->audiences()
            );
        } catch (ConnectionException|MailchimpException $e) {
            $this->apiError = $e->getMessage();

            return $this->audiences = [];
        }
    }

    protected function connectionRules(): array
    {
        $isFormField = Rule::in($this->form()->formFields()->fields()->keys()->all());

        return [
            'list' => ['alpha_num:ascii'],
            'email_field' => [$isFormField],
            'first_name_field' => [$isFormField],
            'last_name_field' => [$isFormField],
            'tags' => ['array'],
            'tags.*' => ['string'],
            'merge_fields' => ['array'],
            'merge_fields.*.key' => ['required', 'string', 'distinct', 'regex:/^[A-Z0-9_]+$/', Rule::notIn(self::DEDICATED_MERGE_TAGS)],
            'merge_fields.*.value' => ['required', $isFormField],
            'groups' => ['array'],
            'groups.*.group' => ['required', 'string', 'distinct'],
            'groups.*.field' => ['required', $isFormField],
            'groups.*.option' => $this->groupOptionRules(),
            'marketing_permissions' => ['array'],
            'marketing_permissions.*.permission' => ['required', 'string', 'distinct'],
            'marketing_permissions.*.field' => ['required', $isFormField],
            'skip_confirmation' => ['boolean'],
        ];
    }

    /**
     * A group mapped to a field with options needs to say which one, otherwise it would
     * be applied whenever any option is chosen. Fields without options don't.
     */
    private function groupOptionRules(): NestedRules
    {
        $fieldsWithOptions = array_keys((new MailchimpGroupOption)->fieldsWithOptions($this->form()));

        return Rule::forEach(fn ($value, $attribute, $data, $group): array => in_array(Arr::get($group, 'field'), $fieldsWithOptions)
            ? ['required', 'string']
            : ['nullable', 'string']);
    }

    protected function processConnection(array $connection): array
    {
        $values = parent::processConnection($connection);

        foreach (['merge_fields', 'groups'] as $grid) {
            $values[$grid] = collect(Arr::get($values, $grid))
                ->map(fn (array $row) => Arr::except($row, 'id'))
                ->all() ?: null;
        }

        return $values;
    }

    public function blueprint(): \Statamic\Fields\Blueprint
    {
        $audiences = $this->audiences();

        return Blueprint::make()->setContents([
            'tabs' => [
                'main' => [
                    'sections' => [
                        [
                            'fields' => [
                                [
                                    'handle' => 'list',
                                    'field' => [
                                        'type' => 'select',
                                        'display' => __('forms-pro::messages.mailchimp_list'),
                                        'instructions' => __('forms-pro::messages.mailchimp_list_instructions'),
                                        'options' => $audiences,
                                        'default' => count($audiences) === 1 ? array_key_first($audiences) : null,
                                        'validate' => ['required'],
                                        'searchable' => true,
                                    ],
                                ],
                                [
                                    'handle' => 'email_field',
                                    'field' => [
                                        'type' => 'form_fields',
                                        'display' => __('Email Address'),
                                        'instructions' => __('forms-pro::messages.mailchimp_email_field_instructions'),
                                        'form' => $this->form()->handle(),
                                        'categories' => ['text', 'contact', 'other'],
                                        'validate' => ['required'],
                                    ],
                                ],
                                [
                                    'handle' => 'first_name_field',
                                    'field' => [
                                        'type' => 'form_fields',
                                        'display' => __('forms-pro::messages.mailchimp_first_name_field'),
                                        'form' => $this->form()->handle(),
                                        'categories' => ['text', 'contact', 'other'],
                                        'clearable' => true,
                                        'width' => 50,
                                    ],
                                ],
                                [
                                    'handle' => 'last_name_field',
                                    'field' => [
                                        'type' => 'form_fields',
                                        'display' => __('forms-pro::messages.mailchimp_last_name_field'),
                                        'form' => $this->form()->handle(),
                                        'categories' => ['text', 'contact', 'other'],
                                        'clearable' => true,
                                        'width' => 50,
                                    ],
                                ],
                                [
                                    'handle' => 'tags',
                                    'field' => [
                                        'type' => 'taggable',
                                        'display' => __('forms-pro::messages.mailchimp_tags'),
                                        'instructions' => __('forms-pro::messages.mailchimp_tags_instructions'),
                                    ],
                                ],
                                [
                                    'handle' => 'merge_fields',
                                    'field' => [
                                        'type' => 'grid',
                                        'mode' => 'table',
                                        'display' => __('forms-pro::messages.mailchimp_merge_fields'),
                                        'instructions' => __('forms-pro::messages.mailchimp_merge_fields_instructions'),
                                        'add_row' => __('forms-pro::messages.mailchimp_add_merge_field'),
                                        'fullscreen' => false,
                                        'reorderable' => false,
                                        'fields' => [
                                            [
                                                'handle' => 'key',
                                                'field' => [
                                                    'type' => 'mailchimp_merge_field',
                                                    'display' => __('forms-pro::messages.mailchimp_merge_field'),
                                                    'url' => cp_route('forms.connect.mailchimp.merge-fields', $this->form()->handle()),
                                                    'validate' => ['required'],
                                                    'width' => 50,
                                                ],
                                            ],
                                            [
                                                'handle' => 'value',
                                                'field' => [
                                                    'type' => 'form_fields',
                                                    'display' => __('forms-pro::messages.form_field'),
                                                    'form' => $this->form()->handle(),
                                                    'validate' => ['required'],
                                                    'width' => 50,
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'handle' => 'groups',
                                    'field' => [
                                        'type' => 'grid',
                                        'mode' => 'table',
                                        'display' => __('Groups'),
                                        'instructions' => __('forms-pro::messages.mailchimp_groups_instructions'),
                                        'add_row' => __('forms-pro::messages.mailchimp_add_group'),
                                        'fullscreen' => false,
                                        'reorderable' => false,
                                        'fields' => [
                                            [
                                                'handle' => 'group',
                                                'field' => [
                                                    'type' => 'mailchimp_group',
                                                    'display' => __('Group'),
                                                    'url' => cp_route('forms.connect.mailchimp.groups', $this->form()->handle()),
                                                    'validate' => ['required'],
                                                    'width' => 33,
                                                ],
                                            ],
                                            [
                                                'handle' => 'field',
                                                'field' => [
                                                    'type' => 'form_fields',
                                                    'display' => __('forms-pro::messages.form_field'),
                                                    'form' => $this->form()->handle(),
                                                    'categories' => ['choice', 'other'],
                                                    'validate' => ['required'],
                                                    'width' => 33,
                                                ],
                                            ],
                                            [
                                                'handle' => 'option',
                                                'field' => [
                                                    'type' => 'mailchimp_group_option',
                                                    'display' => __('forms-pro::messages.mailchimp_group_option'),
                                                    'form' => $this->form()->handle(),
                                                    'width' => 33,
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'handle' => 'marketing_permissions',
                                    'field' => [
                                        'type' => 'mailchimp_marketing_permissions',
                                        'display' => __('forms-pro::messages.mailchimp_marketing_permissions'),
                                        'instructions' => __('forms-pro::messages.mailchimp_marketing_permissions_instructions'),
                                        'form' => $this->form()->handle(),
                                        'url' => cp_route('forms.connect.mailchimp.marketing-permissions', $this->form()->handle()),
                                    ],
                                ],
                                [
                                    'handle' => 'skip_confirmation',
                                    'field' => [
                                        'type' => 'toggle',
                                        'display' => __('forms-pro::messages.mailchimp_skip_confirmation'),
                                        'instructions' => __('forms-pro::messages.mailchimp_skip_confirmation_instructions'),
                                        'default' => false,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function routes(Router $router): void
    {
        $router->get('merge-fields', MailchimpMergeFieldsController::class)->name('merge-fields');
        $router->get('groups', MailchimpGroupsController::class)->name('groups');
        $router->get('marketing-permissions', MailchimpMarketingPermissionsController::class)->name('marketing-permissions');
    }
}
