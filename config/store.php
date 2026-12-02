<?php

/*
| Commercial defaults. Admin → Settings overrides these at runtime.
| All money is integer cents; all percentages are basis points (100 = 1%).
*/

return [
    'currency' => 'USD',
    // Informational only: shown on the quote form as "preferred currency".
    'display_currencies' => ['USD', 'EUR', 'GBP', 'AED', 'CAD', 'AUD'],
    'tax_rate_bps' => (int) env('STORE_TAX_RATE_BPS', 0),
    'tax_label' => 'Tax',
    'tax_on_shipping' => true,
    'shipping_flat_cents' => (int) env('STORE_SHIPPING_FLAT_CENTS', 0),
    'min_order_value_cents' => (int) env('STORE_MIN_ORDER_VALUE_CENTS', 0),
    'quote_validity_days' => 30,
    // Calendar used for quote validity, expiry and negotiated-price windows (owner decision D7).
    // app.timezone stays UTC: stored timestamps are UTC and must not shift.
    'business_timezone' => env('BUSINESS_TIMEZONE', 'Asia/Karachi'),
    'sales_notification_email' => env('SALES_NOTIFICATION_EMAIL', 'info@leamate.com'),
    'quote_rate_limit_per_hour' => (int) env('QUOTE_RATE_LIMIT_PER_HOUR', 5),

    /*
    | Email acceptance (App\Rules\TrustedEmail) for registration, quotes, contact and newsletter.
    | Disposable / temporary domains are rejected (resources/data/disposable-email-domains.txt,
    | refreshed with `php artisan emails:update-blocklist`), plus any domains listed here; and the
    | domain must have a mail server (MX record).
    */
    'email' => [
        'verify_mx' => (bool) env('EMAIL_VERIFY_MX', true),
        'blocked_domains' => array_filter(array_map('trim', explode(',', (string) env('EMAIL_BLOCKED_DOMAINS', '')))),
        'allowed_domains' => array_filter(array_map('trim', explode(',', (string) env('EMAIL_ALLOWED_DOMAINS', '')))),
    ],

    /*
    | Manufacturing and private-label content shown on the homepage and /custom-manufacturing.
    | Edit these lists if the business process or services differ; nothing here is a claim about
    | capacity, certification or history.
    */
    // Ways to work with the business (homepage strip) and the trade terms at a glance (homepage
    // "standard" list). The chatbot reads the same lists, so edit them here only.
    'services' => [
        'wholesale' => ['Wholesale supply', 'Catalogue styles with volume price breaks.'],
        'private_label' => ['Private label', 'Your logo, colours and packaging.'],
        'custom' => ['Custom manufacturing', 'Bespoke patterns from your tech pack.'],
        'raw_leather' => ['Raw leather', 'Hides and skins, quoted by lot.'],
    ],
    'trade_terms' => [
        ['Made in Sialkot', 'Bags, wallets, belts and accessories made in our workshops, from existing styles to bespoke patterns.'],
        ['Pricing you can see', 'Every product shows its minimum order quantity and price breaks. Approved trade accounts see their own group and negotiated pricing.'],
        ['Materials stated plainly', 'Each product page lists the leather type, hardware, finishing and packaging we have verified for that item.'],
        ['Samples before volume', 'Samples are available on request before you commit to a volume order, with specification sheets for catalogue products.'],
        ['Checked before dispatch', 'Goods are quality-checked before they leave us and shipped on the terms in your quotation.'],
    ],

    'manufacturing' => [
        'capabilities' => [
            'Logo embossing or debossing (blind or foil)',
            'Custom colours and leather types',
            'Branded hardware and zip pulls',
            'Linings, stitching and edge finishes',
            'Retail packaging and swing tags',
            'Sample development before production',
        ],
        'process' => [
            ['Brief & requirements', 'Share a tech pack, reference photos or artwork, with target quantities and delivery dates.'],
            ['Design & sampling', 'We develop samples to your specification so materials, colours and branding are approved before production.'],
            ['Production', 'Approved samples go into production with your pricing, quantities and lead time confirmed in a formal quotation.'],
            ['Quality control & delivery', 'Goods are checked before dispatch and shipped to your destination on the agreed terms.'],
        ],
    ],

    // Shorter labels for categories in the header menus only (slug => label). Category pages,
    // breadcrumbs, titles and the footer keep the full category name.
    'nav_labels' => [
        'leather-accessories' => 'Accessories',
    ],

    // Selectable WhatsApp greeting messages (Admin → Settings → WhatsApp).
    // Administrators may also enter a custom message instead.
    'whatsapp_presets' => [
        'services' => 'Hello! I want to know more about your services.',
        'wholesale' => 'Hello! I would like to know more about wholesale pricing and minimum order quantities.',
        'quote' => 'Hello! I would like to request a quote for a bulk order.',
        'private_label' => 'Hello! I am interested in custom or private-label leather products.',
        'samples' => 'Hello! Is it possible to order product samples before placing a wholesale order?',
    ],

    // Website chatbot (Admin → Settings → Chatbot). The API key is read from the
    // environment only and is never sent to the browser.
    'assistant' => [
        // "cloudflare" (default), "anthropic", or "null" (offline). ASSISTANT_PROVIDER is the older name.
        'provider' => env('AI_DEFAULT_PROVIDER', env('ASSISTANT_PROVIDER', 'cloudflare')),
        'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 1024),
        'timeout' => (float) env('ASSISTANT_TIMEOUT', 30),
        'history_messages' => 20, // kept in the visitor's session
        'max_message_length' => 1000,
        'max_products_in_context' => 150,
        'rate_per_minute' => (int) env('ASSISTANT_RATE_PER_MINUTE', 8),
        'rate_per_day' => (int) env('ASSISTANT_RATE_PER_DAY', 80),

        // Provider-specific options. Credentials live in config/services.php (from .env).
        'cloudflare' => [
            // Workers AI model ID. Llama 3.3 70B is published as "@cf/meta/llama-3.3-70b-instruct-fp8-fast".
            'model' => env('CLOUDFLARE_DEFAULT_MODEL', '@cf/meta/llama-3.3-70b-instruct-fp8-fast'),
            // Override to route through Cloudflare AI Gateway, e.g. https://gateway.ai.cloudflare.com/v1/{account}/{gateway}/workers-ai
            'base_url' => env('CLOUDFLARE_AI_BASE_URL', 'https://api.cloudflare.com/client/v4'),
            'temperature' => (float) env('CLOUDFLARE_AI_TEMPERATURE', 0.3),
        ],
        'anthropic' => [
            'model' => env('ASSISTANT_MODEL', 'claude-opus-5-5'),
            'effort' => env('ASSISTANT_EFFORT', 'low'),
        ],
    ],

    'images' => [
        // Name of the image provider binding: "null" (manual workflow only) or "removebg".
        'provider' => env('IMAGE_PROVIDER', 'null'),
        'removebg_key' => env('REMOVEBG_API_KEY'),
        'max_dimension' => 2000,
        'quality' => 82,
    ],

    // Product inbox workflow (docs/PRODUCT_INBOX.md).
    'product_import' => [
        // Shared secret (≥ 32 chars). On the live site it switches POST /api/product-drafts on;
        // on the computer that runs `products:push-drafts` it authenticates the upload.
        'token' => env('PRODUCT_IMPORT_TOKEN'),
        // Where `products:push-drafts` sends drafts, e.g. https://leamate.com (no trailing path).
        'url' => env('PRODUCT_IMPORT_URL'),
        'inbox' => base_path('product-inbox'),
    ],
];
