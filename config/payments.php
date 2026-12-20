<?php

return [
    'org' => [
        'name' => env('ORG_NAME', 'Braj Animal Care'),
        'email' => env('ORG_EMAIL', 'brajanimalcare@gmail.com'),
        // The main BAC number, as the website shows it: used in the site footer.
        'phone' => env('ORG_PHONE', '+91 89237 37924'),
        // The number printed on donation receipts and receipt emails.
        'receipt_phone' => env('ORG_RECEIPT_PHONE', '+91 72170 15360'),
        'website' => env('ORG_WEBSITE', 'https://www.brajanimalcare.com'),
        // The registered office: printed on receipts and in the site footer.
        'address' => env('ORG_ADDRESS', 'Shanti Kutir, Radharaman Ji, Vrindavan, Mathura, Uttar Pradesh 281121'),
        // Where the team works and animals are cared for: shown in the site footer.
        'work_address' => env('ORG_WORK_ADDRESS', 'Braj Animal Care, Bhakti Dhama, Iskcon Temple Gali (Dandi Ashram), behind ISKCON Temple, Raman Reiti, Vrindavan, Mathura, Uttar Pradesh 281121'),
        'logo_url' => env('ORG_LOGO_URL', 'https://www.shriradharaman.com/api/media/file/bac-logo.jpeg'),
        'brand_color' => env('ORG_BRAND_COLOR', '#f20d0d'),
        // Adobe Fonts kit serving proxima-nova and adobe-garamond-pro. The kit
        // must list this site's domain; leave blank to use the free stand-ins.
        'adobe_fonts_kit' => env('ORG_ADOBE_FONTS_KIT'),
        'pan' => env('ORG_PAN', ''),
        'registration_80g' => env('ORG_80G', ''),
        'registration_12a' => env('ORG_12A', ''),
        'darpan_id' => env('ORG_DARPAN', ''),
    ],

    'default_currency' => env('DEFAULT_CURRENCY', 'INR'),

    // Guard rails on the free-amount field so a typo cannot create a ₹0 or
    // ₹10,00,000 "donation" that then has to be refunded.
    /**
     * Record payments the dashboard has no row for, by asking the gateway who
     * paid and creating the transaction (and donor account) from the answer.
     *
     * On means subscriptions predating this dashboard keep producing receipts.
     * Off means their webhooks are logged and dropped, as they were before.
     */
    'adopt_unknown_payments' => (bool) env('ADOPT_UNKNOWN_PAYMENTS', true),

    'one_off' => [
        'min' => (int) env('ONE_OFF_MIN', 100),        // minor units
        'max' => (int) env('ONE_OFF_MAX', 100000000),
        // Minor units. `presets` is the domestic ladder; per-currency keys are
        // looked up as presets_<CODE> and fall back to it when absent. A preset
        // is a bare amount, or an amount with the title and description the
        // main website's contribute page gives it.
        'presets' => [
            ['amount' => 250000, 'title' => 'Milk for Dogs', 'description' => 'Milk for Dogs'],
            ['amount' => 550000, 'title' => 'Paneer for Dogs', 'description' => 'Paneer for Dogs'],
            ['amount' => 750000, 'title' => 'Dogs and Monkeys', 'description' => 'Paneer for Dogs and fruits for Monkeys'],
            ['amount' => 900000, 'title' => 'Dogs Monkeys and Cows', 'description' => 'Paneer for Dogs, fruits for Monkeys, chaara for Cows'],
        ],
        'presets_USD' => [1000, 2500, 5000, 10000],            // $10 - $100
    ],

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'total_count' => (int) env('RAZORPAY_TOTAL_COUNT', 120),
    ],

    'stripe' => [
        'publishable_key' => env('STRIPE_PUBLISHABLE_KEY'),
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'tolerance' => (int) env('STRIPE_WEBHOOK_TOLERANCE', 300),
    ],

    'paypal' => [
        'mode' => env('PAYPAL_MODE', 'sandbox'),   // sandbox | live
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'secret' => env('PAYPAL_SECRET'),
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
    ],

    'receipts' => [
        // Turn OFF if the n8n workflows are emailing receipts, or donors get the
        // same receipt twice from two systems. Exactly one should own this.
        'email' => env('RECEIPT_EMAIL_ENABLED', true),
        'bcc' => array_filter(explode(',', (string) env('RECEIPT_EMAIL_BCC', ''))),
    ],

    // Gotenberg renders receipt PDFs. Same service the n8n workflows use.
];
