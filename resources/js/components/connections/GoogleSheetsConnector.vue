<script setup lang="ts">
import { ConnectionList, ConnectionSummary } from '@statamic/cms';
import { Alert, Badge, Description, Heading, Icon, Input, Label } from '@statamic/cms/ui';
import GoogleSheetsSetupInstructions from './GoogleSheetsSetupInstructions.vue';

defineEmits(['update:modelValue']);

const props = defineProps({
    form: Object,
    modelValue: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
    blueprint: Object,
    meta: { type: Object, default: () => ({}) },
    defaults: Object,
    isConfigured: Boolean,
    serviceAccount: String,
    apiError: String,
    reservedFields: { type: Array, default: () => [] },
});

const tabName = (sheet: { id: string; tab?: number }): string => props.meta[sheet.id]?.tab?.options?.[sheet.tab];
</script>

<template>
    <div v-if="isConfigured">
        <Alert v-if="apiError" variant="error" icon="alert-warning-exclamation-mark" class="mb-6">
            <Heading :text="__('forms-pro::messages.google_sheets_api_error')" />
            <Description :text="__(apiError)" class="mt-1" />
        </Alert>

        <Alert v-if="reservedFields.length" variant="warning" icon="alert-warning-exclamation-mark" class="mb-6">
            <Description
                v-for="field in reservedFields"
                :key="field"
                :text="__('forms-pro::messages.google_sheets_reserved_column', { field })"
            />
        </Alert>

        <div v-if="serviceAccount" class="mb-6">
            <Label :text="__('forms-pro::messages.google_sheets_service_account')" />
            <Description :text="__('forms-pro::messages.google_sheets_service_account_instructions')" class="mt-1" />
            <Input :model-value="serviceAccount" read-only copyable class="mt-2 font-mono text-xs" />
        </div>

        <Label :text="__('forms-pro::messages.google_sheets_spreadsheets')" class="mb-2" />

        <ConnectionList
            :model-value="modelValue"
            :errors
            :defaults
            :blueprint
            :meta
            name="google-sheets-connection"
            :add-label="__('forms-pro::messages.google_sheets_add_spreadsheet')"
            :description="__('forms-pro::messages.google_sheets_instructions')"
            :delete-heading="__('forms-pro::messages.google_sheets_delete_spreadsheet')"
            :delete-description="__('forms-pro::messages.google_sheets_delete_confirmation')"
            :always-label="__('forms-pro::messages.google_sheets_always_add_row')"
            :if-label="__('forms-pro::messages.google_sheets_add_row_if')"
            @update:model-value="$emit('update:modelValue', $event)"
        >
            <template #header="{ item: sheet, collapsed }">
                <Badge size="lg" pill color="white" class="px-3 text-gray-950 gap-1">
                    <Icon name="forms-pro::google-sheets" class="size-3.5 me-1" />
                    {{ tabName(sheet) ?? __('forms-pro::messages.google_sheets_new_spreadsheet') }}
                </Badge>
                <ConnectionSummary v-show="collapsed" :conditions="sheet.conditions" />
            </template>
        </ConnectionList>
    </div>

    <GoogleSheetsSetupInstructions v-else />
</template>
