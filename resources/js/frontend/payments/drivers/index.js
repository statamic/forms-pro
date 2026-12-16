import stripe from './stripe';

const drivers = { stripe };

export function driverFor(config) {
    const driver = drivers[config.provider];

    if (!driver) throw new Error(`Forms Pro: There is no "${config.provider}" payment provider.`);

    return driver(config);
}
