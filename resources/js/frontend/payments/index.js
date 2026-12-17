import { amountFor } from './amount';
import { driverFor } from './drivers';

const payments = new WeakMap();

let listening = false;

class PaymentError extends Error {}

export function init(root = document) {
    root.querySelectorAll('[data-forms-pro-payment]').forEach((container) => {
        const form = container.closest('form');

        if (form && !payments.has(form)) {
            payments.set(form, mount(form, container));
        }
    });

    if (!listening) {
        document.addEventListener('submit', handleSubmit);
        listening = true;
    }
}

function mount(form, container) {
    const config = JSON.parse(container.dataset.config);
    const appearance = container.dataset.appearance ? JSON.parse(container.dataset.appearance) : {};
    const layout = container.dataset.layout || 'tabs';
    const target = container.querySelector('[data-payment-element]') ?? container;
    const errorEl = container.querySelector('[data-payment-error]');

    const payment = {
        driver: driverFor(config),
        amount: 0,

        get isActive() {
            return this.amount > 0 && isVisible(container);
        },

        showError(message, { displayed = false } = {}) {
            if (errorEl) {
                errorEl.textContent = displayed ? '' : message;
                errorEl.hidden = displayed || !message;
            }

            if (message) {
                form.dispatchEvent(new CustomEvent('forms-pro:payment-error', { bubbles: true, detail: { message } }));
            }
        },
    };

    const update = () => {
        payment.amount = amountFor(config, config.amount_field ? fieldValue(form, config.amount_field) : null);

        container.toggleAttribute('data-payment-inactive', payment.amount <= 0);

        if (payment.amount > 0) {
            payment.driver
                .mount(target, payment.amount, { appearance, layout })
                .catch((error) => payment.showError(error.message));
        }
    };

    if (config.amount_field) {
        form.addEventListener('input', (e) => e.target.name === config.amount_field && update());
        form.addEventListener('change', (e) => e.target.name === config.amount_field && update());
    }

    update();

    return payment;
}

function fieldValue(form, name) {
    const input = form.elements.namedItem(name);

    return input?.value ?? null;
}

function isVisible(element) {
    return element.offsetParent !== null || element.getClientRects().length > 0;
}

export function isActive(form) {
    return payments.get(form)?.isActive ?? false;
}

export async function prepare(form) {
    const payment = payments.get(form);

    if (!payment?.isActive) return;

    payment.showError(null);

    const error = await payment.driver.prepare();

    if (error) fail(payment, error);
}

export async function complete(form, response) {
    const payment = payments.get(form);

    if (!payment || !response?.payment) return false;

    const error = await payment.driver.complete(response.payment);

    if (error) fail(payment, error);

    return true;
}

function fail(payment, { message, displayed }) {
    payment.showError(message, { displayed });

    throw new PaymentError(message);
}

export function isPaymentError(error) {
    return error instanceof PaymentError;
}

async function handleSubmit(e) {
    const form = e.target;

    if (e.defaultPrevented || !(form instanceof HTMLFormElement) || !isActive(form)) return;

    e.preventDefault();

    const submitters = [...form.elements].filter((element) => element.type === 'submit');

    const busy = (value) => {
        form.toggleAttribute('aria-busy', value);
        submitters.forEach((button) => (button.disabled = value));
    };

    busy(true);

    try {
        await prepare(form);

        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form, e.submitter),
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (response.status === 400) {
            HTMLFormElement.prototype.submit.call(form);
            return;
        }

        const json = await response.json();

        if (!(await complete(form, json))) {
            window.location.href = json.redirect || window.location.href;
        }
    } catch (error) {
        if (!isPaymentError(error)) {
            console.error(error);
            payments.get(form)?.showError(error.message);
        }

        busy(false);
    }
}
