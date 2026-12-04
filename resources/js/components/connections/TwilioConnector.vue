<script setup lang="ts">
import { computed } from 'vue';
import { ConnectionFields, ConnectionList, ConnectionRules, ConnectionSummary } from '@statamic/cms';
import { Alert, Badge, Description, Heading, Icon, Label } from '@statamic/cms/ui';
import TwilioSetupInstructions from './TwilioSetupInstructions.vue';

defineEmits(['update:modelValue']);

const props = defineProps({
    form: Object,
    modelValue: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
    blueprint: Object,
    meta: { type: Object, default: () => ({}) },
    defaults: Object,
    isConfigured: Boolean,
    apiError: String,
});

const hasSenders = computed<boolean>(() => (props.defaults.meta.from.options ?? []).length > 0);

const recipientLabel = (notification: { to?: string }): string => {
    return props.defaults.meta.to.options?.find((option) => option.value === notification.to)?.label ?? notification.to;
};
</script>

<template>
    <div v-if="isConfigured">
        <Alert v-if="apiError" variant="error" icon="alert-warning-exclamation-mark" class="mb-6">
            <Heading :text="__('forms-pro::messages.twilio_api_error')" />
            <Description :text="__(apiError)" class="mt-1" />
        </Alert>

        <Alert v-else-if="!hasSenders" variant="warning" icon="alert-warning-exclamation-mark" class="mb-6">
            <Description :text="__('forms-pro::messages.twilio_no_senders')" />
        </Alert>

        <Label :text="__('forms-pro::messages.notifications')" class="mb-2" />

        <ConnectionList
            :model-value="modelValue"
            :errors
            :defaults
            :blueprint
            :meta
            name="twilio-connection"
            :add-label="__('forms-pro::messages.add_notification')"
            :description="__('forms-pro::messages.twilio_instructions')"
            :delete-heading="__('forms-pro::messages.twilio_delete_notification')"
            :delete-description="__('forms-pro::messages.twilio_delete_confirmation')"
            @update:model-value="$emit('update:modelValue', $event)"
        >
            <template #header="{ item: notification, collapsed }">
                <Badge size="lg" pill color="white" class="px-3 text-gray-950 gap-1">
                    <Icon name="forms-pro::twilio" class="size-3.5 me-1" />
                    {{ recipientLabel(notification) ?? __('forms-pro::messages.new_notification') }}
                </Badge>
                <ConnectionSummary
                    v-show="collapsed"
                    :conditions="notification.conditions"
                    :fallback="notification.body"
                />
            </template>

            <template #default="{ item: notification }">
                <ConnectionRules
                    v-model:conditions="notification.conditions"
                    :always-label="__('Always send')"
                    :if-label="__('Send if...')"
                >
                    <template #then>
                        <ConnectionFields>
                            <template #before>
                                <Alert
                                    v-if="notification.to?.startsWith('field:')"
                                    variant="warning"
                                    icon="alert-warning-exclamation-mark"
                                    class="mb-4"
                                >
                                    <Description :text="__('forms-pro::messages.twilio_to_field_warning')" />
                                </Alert>
                            </template>
                        </ConnectionFields>
                    </template>
                </ConnectionRules>
            </template>
        </ConnectionList>
    </div>

    <TwilioSetupInstructions v-else />
</template>
