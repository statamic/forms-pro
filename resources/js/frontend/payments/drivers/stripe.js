const STRIPE_JS_URL = 'https://js.stripe.com/v3/';

let loading = null;

function loadStripe(key) {
    loading ??= new Promise((resolve, reject) => {
        if (window.Stripe) return resolve(window.Stripe);

        const script = document.createElement('script');
        script.src = STRIPE_JS_URL;
        script.async = true;
        script.onload = () => resolve(window.Stripe);
        script.onerror = () => {
            loading = null;
            reject(new Error('Forms Pro: Stripe.js could not be loaded.'));
        };

        document.head.appendChild(script);
    });

    return loading.then((Stripe) => Stripe(key));
}

export default function stripeDriver(config) {
    let stripe = null;
    let elements = null;

    return {
        get isMounted() {
            return elements !== null;
        },

        async mount(target, amount, { appearance = {}, layout = 'tabs' } = {}) {
            if (elements) {
                elements.update({ amount });
                return;
            }

            stripe ??= await loadStripe(config.key);

            elements = stripe.elements({
                mode: 'payment',
                amount,
                currency: config.currency,
                excludedPaymentMethodTypes: config.excluded_payment_method_types,
                appearance,
            });

            elements.create('payment', { layout }).mount(target);
        },

        async prepare() {
            const { error } = await elements.submit();

            return error ? { message: error.message, displayed: error.type === 'validation_error' } : null;
        },

        async complete(payment) {
            const response = await fetch(payment.confirm_url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) throw new Error('Forms Pro: The payment could not be confirmed.');

            const { client_secret: clientSecret, return_url: returnUrl } = await response.json();

            const { error } = await stripe.confirmPayment({
                elements,
                clientSecret,
                confirmParams: { return_url: returnUrl },
                redirect: 'if_required',
            });

            if (error) return { message: error.message, displayed: error.type === 'card_error' };

            window.location.href = returnUrl;

            return null;
        },
    };
}
