import { complete, init, install, isActive, isPaymentError, prepare } from './frontend/payments';

// Every payment field loads this script, so it only sets itself up once per page.
if (!window.FormsProPayments) {
    window.FormsProPayments = { init, prepare, complete, isActive, isPaymentError };

    window.FormsPro ??= {};
    window.FormsPro.payments ??= window.FormsProPayments;

    install();
}
