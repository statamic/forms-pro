const STRIPE_JS_URL = 'https://js.stripe.com/v3/';

let loading = null;

export function loadStripe(key) {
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

export function toMinorUnits(value, decimals) {
    const amount = Number.parseFloat(value);

    const minor = Number.isFinite(amount) && amount > 0 ? Math.round(amount * 10 ** decimals) : 0;

    // Stripe takes up to eight digits.
    return minor <= 99999999 ? minor : 0;
}

export function elementsOptions(config, amount, appearance = {}) {
    return {
        mode: 'payment',
        amount,
        currency: config.currency,
        excludedPaymentMethodTypes: config.excluded_payment_method_types,
        appearance,
    };
}

export function isConfirmUrl(config, url) {
    if (!url) return false;

    const { pathname } = new URL(url, window.location.href);
    const [before, after] = config.confirm_path.split('/-/-/');

    return pathname.startsWith(before + '/') && pathname.endsWith('/' + after);
}

/**
 * Fetches the signed confirm URL the server returned, confirms the payment in the browser,
 * then goes to the return URL, which finalizes the submission and sends the visitor on.
 * Redirect-based methods (iDEAL, PayPal, bank 3DS) leave the page and come back to it themselves.
 */
export async function confirm(stripe, elements, confirmUrl) {
    const response = await fetch(confirmUrl, {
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

    if (error) return { error };

    window.location.href = returnUrl;

    return { error: null };
}
