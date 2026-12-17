<?php

return [
    'stripe_payment' => [
        'config' => [
            'amount_type' => 'Amount',
            'amount_type_fixed' => 'Fixed amount',
            'amount_type_field' => 'From a field',
            'amount' => 'Amount',
            'amount_field' => 'Amount Field',
            'amount_field_instructions' => 'A Number or Currency field. Its value is charged in the currency below.',
            'description' => 'Description',
            'description_instructions' => 'Shown on the payment in Stripe and on the receipt.',
            'email_field' => 'Email Field',
            'email_field_instructions' => 'Stripe will send a receipt to this email address.',
        ],
        'statuses' => [
            'pending' => 'Pending',
            'paid' => 'Paid',
            'failed' => 'Failed',
            'refunded' => 'Refunded',
        ],
        'refunded_on' => 'Refunded :date',
        'amount' => 'Amount',
        'method' => 'Method',
        'status' => 'Status',
    ],
    'address' => [
        'config' => [
            'default_country' => 'Default Country',
        ],
        'labels' => [
            'line_1' => 'Address Line 1',
            'line_2' => 'Address Line 2',
            'city' => 'Town / City',
            'region' => 'State / Province / Region',
            'country' => 'Country',

            'postal_code' => 'Postal Code',
            'postcode' => 'Postcode',
            'zip' => 'ZIP Code',
            'eircode' => 'Eircode',
            'pin' => 'PIN Code',

            'state' => 'State',
            'province' => 'Province',
            'county' => 'County',
            'prefecture' => 'Prefecture',
            'department' => 'Department',
            'emirate' => 'Emirate',
            'district' => 'District',
            'oblast' => 'Region',
        ],
    ],
];
