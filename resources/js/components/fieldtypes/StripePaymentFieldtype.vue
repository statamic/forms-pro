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
import { amountFor } from '../../frontend/payments/amount';
import { driverFor } from '../../frontend/payments/drivers';
import { statusDot } from './stripePaymentStatus';

const emit = defineEmits(Fieldtype.emits);
const props = defineProps(Fieldtype.props);
const { expose } = Fieldtype.use(emit, props);
defineExpose(expose);

const { values } = injectPublishContext();
const setPaymentField = inject('formsProSetPaymentField', null);

const target = useTemplateRef('target');
const error = ref(null);
const payment = ref(props.value);
const refunding = ref(false);
const confirmingRefund = ref(false);

const config = computed(() => props.meta.stripe);
const collecting = computed(() => setPaymentField !== null && !payment.value?.intent);
const canRefund = computed(() => props.meta.can_refund && props.meta.refund_url && payment.value?.status === 'paid');

const hint = computed(() => {
    if (payment.value.status === 'refunded' && payment.value.refunded_at) {
        return __('forms-pro::fieldtypes.stripe_payment.refunded_on', {
            date: DateFormatter.format(payment.value.refunded_at * 1000, 'date'),
        });
    }

    return __(`forms-pro::fieldtypes.stripe_payment.statuses.${payment.value.status}`);
});

const amount = computed(() => amountFor(config.value, values.value?.[config.value.amount_field]));

const driver = driverFor(config.value);

const mount = async () => {
    if (amount.value <= 0) return;

    await driver.mount(target.value, amount.value, { appearance: appearance() });
};

const appearance = () => {
    const brand = getComputedStyle(document.documentElement).getPropertyValue('--automagic-brand').trim();
    const dark = document.documentElement.classList.contains('dark');

    return {
        theme: dark ? 'night' : 'stripe',
        variables: brand ? { colorPrimary: brand } : {},
    };
};

const paymentField = {
    get isActive() {
        return amount.value > 0 && driver.isMounted;
    },

    async prepare() {
        error.value = null;

        const failure = await driver.prepare();

        if (failure) fail(failure);
    },

    async complete(response) {
        if (!response.payment) return false;

        const failure = await driver.complete(response.payment);

        if (failure) fail(failure);

        return true;
    },
};

const fail = ({ message, displayed }) => {
    if (!displayed) error.value = message;

    throw new Error(message);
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

    setPaymentField(paymentField);
    mount().catch((e) => (error.value = e.message));
});

onBeforeUnmount(() => {
    if (collecting.value) setPaymentField(null);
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
