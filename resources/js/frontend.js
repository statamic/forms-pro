import alpineDriver from './frontend/alpine-driver';
import { init as initAddressFields } from './frontend/address';
import { complete, init as initPayments, isActive, isPaymentError, prepare } from './frontend/payments';

document.addEventListener('alpine:init', () => {
    Alpine.data('formsPro', alpineDriver);
});

const init = () => {
    initAddressFields();
    initPayments();
};

document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();

const payments = { isActive, prepare, complete, isPaymentError };

export { initAddressFields, initPayments, payments };
