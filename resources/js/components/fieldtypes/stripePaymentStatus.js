export const statusColor = (status) =>
    ({
        paid: 'green',
        pending: 'amber',
        failed: 'red',
        refunded: 'gray',
    })[status] ?? 'gray';
