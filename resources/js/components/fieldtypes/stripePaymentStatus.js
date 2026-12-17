export const statusDot = (status) =>
    ({
        paid: 'bg-green-600',
        pending: 'bg-amber-500',
        failed: 'bg-red-600',
        refunded: 'bg-gray-400',
    })[status] ?? 'bg-gray-400';
