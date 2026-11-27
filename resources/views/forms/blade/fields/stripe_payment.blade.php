{{--
    The Stripe Payment Element is mounted into `data-payment-element`.
    - `data-appearance` takes Stripe's Appearance API options as JSON.
    - `data-layout` is "tabs", "accordion" or "auto".
    - `data-payment-error` shows confirmation errors, like a declined card.
--}}

<div
    data-forms-pro-payment
    data-config="{{ $stripe }}"
    data-layout="tabs"
    data-appearance="{}"
>
    <div data-payment-element></div>
    <p data-payment-error role="alert" @unless ($error) hidden @endunless>{{ $error }}</p>
</div>
<script src="{{ $payments_js_url }}" defer></script>
