import { confirm, elementsOptions, isConfirmUrl, loadStripe, toMinorUnits } from './stripe';

const payments = new WeakMap();

class PaymentError extends Error {}

/**
 * Mounts Stripe's Payment Element into each payment field on the page.
 * The field's view loads this script itself, so templates don't need changing.
 */
export function init(root = document) {
    root.querySelectorAll('[data-forms-pro-payment]').forEach((container) => {
        const form = container.closest('form');

        if (form && !payments.has(form)) {
            payments.set(form, mount(form, container));
        }
    });
}

function mount(form, container) {
    const config = JSON.parse(container.dataset.config);
    const appearance = container.dataset.appearance ? JSON.parse(container.dataset.appearance) : {};
    const layout = container.dataset.layout || 'tabs';
    const target = container.querySelector('[data-payment-element]') ?? container;
    const errorEl = container.querySelector('[data-payment-error]');

    const payment = {
        form,
        container,
        config,
        stripe: null,
        elements: null,
        amount: 0,

        get isActive() {
            return this.amount > 0 && isVisible(container);
        },

        showError(message) {
            if (errorEl) {
                errorEl.textContent = message;
                errorEl.hidden = !message;
            }

            if (message) {
                form.dispatchEvent(new CustomEvent('forms-pro:payment-error', { bubbles: true, detail: { message } }));
            }
        },
    };

    const update = async () => {
        payment.amount = config.amount_field
            ? toMinorUnits(fieldValue(form, config.amount_field), config.decimals)
            : config.amount;

        container.toggleAttribute('data-payment-inactive', payment.amount <= 0);

        if (payment.amount <= 0) return;

        if (payment.elements) {
            payment.elements.update({ amount: payment.amount });
            return;
        }

        payment.stripe ??= await loadStripe(config.key);
        payment.elements = payment.stripe.elements(elementsOptions(config, payment.amount, appearance));
        payment.elements.create('payment', { layout }).mount(target);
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

/**
 * Whether submitting this form should take a payment. The server decides for itself,
 * so this only decides whether the browser needs to collect payment details first.
 */
export function isActive(form) {
    return payments.get(form)?.isActive ?? false;
}

/**
 * Validates the payment details and opens the wallet sheet for Apple Pay and Google Pay.
 * Throws when the details are incomplete; Stripe shows the error in the Element.
 */
export async function prepare(form) {
    const payment = payments.get(form);

    if (!payment?.isActive) return;

    payment.showError(null);

    const { error } = await payment.elements.submit();

    if (error) throw new PaymentError(error.message);
}

/**
 * Takes the JSON response from submitting the form, and confirms the payment.
 * Returns false when the server didn't hold the submission for payment.
 */
export async function complete(form, response) {
    const payment = payments.get(form);

    if (!payment || !isConfirmUrl(payment.config, response?.redirect)) return false;

    const { error } = await confirm(payment.stripe, payment.elements, response.redirect);

    if (error) {
        payment.showError(error.message);
        throw new PaymentError(error.message);
    }

    return true;
}

export function isPaymentError(error) {
    return error instanceof PaymentError;
}

/**
 * Forms without their own JavaScript are submitted with AJAX, so the payment can be
 * confirmed on the page. When validation fails, the form is submitted again natively,
 * so the errors render in the template's own markup exactly as they would otherwise.
 * Nothing has been created at that point, as core validates before holding anything.
 *
 * This listens on the document, so a form's own submit handler runs first. Forms that
 * submit with their own JavaScript call preventDefault() and use prepare() and complete().
 */
async function handleSubmit(e) {
    const form = e.target;

    if (e.defaultPrevented || !(form instanceof HTMLFormElement) || !isActive(form)) return;

    e.preventDefault();

    const submitters = form.querySelectorAll('[type="submit"]');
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

export function install() {
    document.addEventListener('submit', handleSubmit);

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', () => init()) : init();
}
