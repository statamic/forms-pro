import alpineDriver from './frontend/alpine-driver';
import { init as initAddressFields } from './frontend/address';

document.addEventListener('alpine:init', () => {
    Alpine.data('formsPro', alpineDriver);
});

document.readyState === 'loading'
    ? document.addEventListener('DOMContentLoaded', () => initAddressFields())
    : initAddressFields();

// The payment field loads its own script, which may run before or after this one.
const payments = {
    prepare: (...args) => window.FormsProPayments.prepare(...args),
    complete: (...args) => window.FormsProPayments.complete(...args),
};

export { initAddressFields, payments };
