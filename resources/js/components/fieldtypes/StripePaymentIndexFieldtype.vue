<script>
import { IndexFieldtype } from '@statamic/cms';

export default {
    mixins: [IndexFieldtype],
};
</script>

<template>
    <div v-if="value" class="flex items-center gap-2 whitespace-nowrap">
        <span
            class="size-2 shrink-0 rounded-full"
            :class="{
                'bg-green-600': value.status === 'paid',
                'bg-amber-500': value.status === 'pending',
                'bg-red-600': value.status === 'failed',
                'bg-gray-400': value.status === 'refunded',
            }"
            :title="__(`forms-pro::fieldtypes.stripe_payment.statuses.${value.status}`)"
        />
        <span>{{ value.amount }}</span>
    </div>
</template>
