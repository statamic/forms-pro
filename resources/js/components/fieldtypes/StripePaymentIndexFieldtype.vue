<script>
import { IndexFieldtype } from '@statamic/cms';
import { statusDot } from './stripePaymentStatus';

export default {
    mixins: [IndexFieldtype],

    methods: {
        statusDot,
    },
};
</script>

<template>
    <a
        v-if="value"
        :href="value.dashboard_url"
        target="_blank"
        class="flex items-center gap-2 whitespace-nowrap hover:underline"
        :title="__('forms-pro::messages.payment_view_in_stripe')"
    >
        <span
            class="size-2 shrink-0 rounded-full"
            :class="statusDot(value.status)"
            :title="__(`forms-pro::fieldtypes.stripe_payment.statuses.${value.status}`)"
        />
        <span>{{ value.amount }}</span>
        <span v-if="value.status === 'refunded'" class="text-gray-500 dark:text-gray-400">
            {{ __('forms-pro::fieldtypes.stripe_payment.statuses.refunded') }}
        </span>
    </a>
</template>
