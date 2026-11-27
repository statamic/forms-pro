<script setup>
import { Fieldtype } from '@statamic/cms';
import { Badge, Button, ConfirmationModal, Description, ErrorMessage, injectPublishContext } from '@statamic/cms/ui';
import axios from 'axios';
import { computed, inject, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import { confirm, elementsOptions, isConfirmUrl, loadStripe, toMinorUnits } from '../../frontend/payments/stripe';
import { statusColor } from './stripePaymentStatus';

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

    <div v-else-if="payment" class="flex flex-wrap items-center gap-x-6 gap-y-3">
        <dl class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
            <div>
                <dt class="text-gray-500">{{ __('forms-pro::fieldtypes.stripe_payment.amount') }}</dt>
                <dd class="font-medium">{{ meta.formatted_amount }}</dd>
            </div>
            <div v-if="payment.method">
                <dt class="text-gray-500">{{ __('forms-pro::fieldtypes.stripe_payment.method') }}</dt>
                <dd class="font-medium">{{ payment.method }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">{{ __('forms-pro::fieldtypes.stripe_payment.status') }}</dt>
                <dd>
                    <Badge
                        :color="statusColor(payment.status)"
                        :text="__(`forms-pro::fieldtypes.stripe_payment.statuses.${payment.status}`)"
                        pill
                    />
                </dd>
            </div>
        </dl>

        <div class="ms-auto flex gap-2">
            <Button
                v-if="meta.dashboard_url"
                :href="meta.dashboard_url"
                target="_blank"
                size="sm"
                icon-append="external-link"
                :text="__('forms-pro::messages.payment_view_in_stripe')"
            />
            <Button
                v-if="meta.refund_url && payment.status === 'paid'"
                size="sm"
                variant="danger"
                :text="__('forms-pro::messages.payment_refund')"
                @click="confirmingRefund = true"
            />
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
