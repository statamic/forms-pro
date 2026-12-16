export function amountFor(config, fieldValue) {
    if (!config.amount_field) return config.amount;

    const amount = Number.parseFloat(fieldValue);
    const minor = Number.isFinite(amount) && amount > 0 ? Math.round(amount * 10 ** config.decimals) : 0;

    return minor <= 99999999 ? minor : 0;
}
