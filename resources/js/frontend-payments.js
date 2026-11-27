import { complete, init, install, isActive, isPaymentError, prepare } from './frontend/payments';

if (!window.FormsProPayments) {
    window.FormsProPayments = { init, prepare, complete, isActive, isPaymentError };

    window.FormsPro ??= {};
    window.FormsPro.payments ??= window.FormsProPayments;

    install();
}
