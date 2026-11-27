<script setup>
import { DateFormatter, Fieldtype } from '@statamic/cms';
import {
    Button,
    ConfirmationModal,
    Description,
    Dropdown,
    DropdownItem,
    DropdownMenu,
    ErrorMessage,
    injectPublishContext,
} from '@statamic/cms/ui';
import axios from 'axios';
import { computed, inject, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import { confirm, elementsOptions, isConfirmUrl, loadStripe, toMinorUnits } from '../../frontend/payments/stripe';
import { statusDot } from './stripePaymentStatus';

const emit = defineEmits(Fieldtype.emits);
const props = defineProps(Fieldtype.props);
const { expose } = Fieldtype.use(emit, props);
defineExpose(expose);

const { values } = injectPublishContext();
const payments = inject('formsProPayments', null);

const target = useTemplateRef('target');
const error = ref(null);
const payment = ref(props.value);
const refunding = ref(false);
const confirmingRefund = ref(false);

const config = computed(() => props.meta.stripe);
const collecting = computed(() => payments !== null && !payment.value?.intent);
const canRefund = computed(() => props.meta.refund_url && payment.value?.status === 'paid');

const hint = computed(() => {
    if (payment.value.status === 'refunded' && payment.value.refunded_at) {
        return __('forms-pro::fieldtypes.stripe_payment.refunded_on', {
            date: DateFormatter.format(payment.value.refunded_at * 1000, 'date'),
        });
    }

    return __(`forms-pro::fieldtypes.stripe_payment.statuses.${payment.value.status}`);
});

const amount = computed(() => {
    if (!config.value.amount_field) return config.value.amount;

    return toMinorUnits(values.value?.[config.value.amount_field], config.value.decimals);
});

let stripe = null;
let elements = null;

const mount = async () => {
    if (amount.value <= 0) return;

    if (elements) {
        elements.update({ amount: amount.value });
        return;
    }

    stripe ??= await loadStripe(config.value.key);
    elements = stripe.elements(elementsOptions(config.value, amount.value, appearance()));
    elements.create('payment', { layout: 'tabs' }).mount(target.value);
};

const appearance = () => {
    const brand = getComputedStyle(document.documentElement).getPropertyValue('--automagic-brand').trim();
    const dark = document.documentElement.classList.contains('dark');

    return {
        theme: dark ? 'night' : 'stripe',
        variables: brand ? { colorPrimary: brand } : {},
    };
};

const registration = {
    get isActive() {
        return amount.value > 0 && elements !== null;
    },

    async prepare() {
        error.value = null;

        const { error: submitError } = await elements.submit();

        if (submitError) throw new Error(submitError.message);
    },

    async complete(redirect) {
        if (!isConfirmUrl(config.value, redirect)) return false;

        const { error: confirmError } = await confirm(stripe, elements, redirect);

        if (confirmError) {
            error.value = confirmError.message;
            throw new Error(confirmError.message);
        }

        return true;
    },
};

const refund = () => {
    refunding.value = true;

    axios
        .post(props.meta.refund_url)
        .then(({ data }) => {
            payment.value = data;
            Statamic.$toast.success(__('forms-pro::messages.payment_refunded'));
        })
        .catch(() => Statamic.$toast.error(__('Something went wrong')))
        .finally(() => {
            refunding.value = false;
            confirmingRefund.value = false;
        });
};

watch(amount, () => collecting.value && mount());

onMounted(() => {
    if (!collecting.value) return;

    payments.register(registration);
    mount().catch((e) => (error.value = e.message));
});

onBeforeUnmount(() => {
    if (collecting.value) payments.register(null);
});
</script>

<template>
    <div v-if="collecting">
        <div ref="target" />
        <ErrorMessage v-if="error" :text="error" class="mt-2" />
    </div>

    <div
        v-else-if="payment"
        class="shadow-ui-sm flex w-full items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-900"
    >
        <span class="size-2 shrink-0 rounded-full" :class="statusDot(payment.status)" />

        <div class="line-clamp-1 text-gray-600 dark:text-gray-300">
            {{ meta.formatted_amount }}
            <span v-if="payment.method" class="text-gray-500 dark:text-gray-400">· {{ payment.method }}</span>
        </div>

        <div class="flex flex-1 items-center justify-end gap-2">
            <div class="text-2xs tracking-tight whitespace-nowrap text-gray-500" v-text="hint" />

            <Dropdown v-if="meta.dashboard_url || canRefund">
                <template #trigger>
                    <Button icon="dots" variant="ghost" size="xs" :aria-label="__('Open dropdown menu')" />
                </template>
                <DropdownMenu>
                    <DropdownItem
                        v-if="meta.dashboard_url"
                        :text="__('forms-pro::messages.payment_view_in_stripe')"
                        :href="meta.dashboard_url"
                        target="_blank"
                    />
                    <DropdownItem
                        v-if="canRefund"
                        :text="__('forms-pro::messages.payment_refund')"
                        variant="destructive"
                        @click="confirmingRefund = true"
                    />
                </DropdownMenu>
            </Dropdown>
        </div>

        <ConfirmationModal
            v-model:open="confirmingRefund"
            :title="__('forms-pro::messages.payment_refund')"
            :body-text="__('forms-pro::messages.payment_refund_confirmation', { amount: meta.formatted_amount })"
            :button-text="__('forms-pro::messages.payment_refund')"
            :busy="refunding"
            danger
            @confirm="refund"
        />
    </div>

    <Description v-else :text="meta.formatted_amount ?? '—'" />
</template>
