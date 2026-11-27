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
    <div v-if="value" class="flex items-center gap-2 whitespace-nowrap">
        <span
            class="size-2 shrink-0 rounded-full"
            :class="statusDot(value.status)"
            :title="__(`forms-pro::fieldtypes.stripe_payment.statuses.${value.status}`)"
        />
        <span>{{ value.amount }}</span>
    </div>
</template>
