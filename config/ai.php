<?php

declare(strict_types=1);

return [
    'assistant_name' => 'Zyra',

    'default_model' => 'gpt-4o-mini',

    /*
    |--------------------------------------------------------------------------
    | OpenAI Admin API key (org Usage / Costs)
    |--------------------------------------------------------------------------
    |
    | Required for Settings → Zyra usage → “OpenAI platform” sync.
    | Prefer an Admin key from OpenAI → Organization → Admin keys.
    | Can also be stored encrypted in ai_settings.admin_api_key.
    |
    */
    'openai_admin_api_key' => env('OPENAI_ADMIN_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Ops timezone for “today” / analytics date filters
    |--------------------------------------------------------------------------
    */
    'timezone' => env('AI_TIMEZONE', env('APP_TIMEZONE', 'Africa/Cairo')),

    /*
    |--------------------------------------------------------------------------
    | Rate limits (per staff user)
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'messages_per_minute' => (int) env('AI_MESSAGES_PER_MINUTE', 20),
        'messages_per_day' => (int) env('AI_MESSAGES_PER_DAY', 100),
        'tokens_per_day' => (int) env('AI_TOKENS_PER_DAY', 200000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Moderation / injection classifier
    |--------------------------------------------------------------------------
    */
    'moderation' => [
        'enabled' => (bool) env('AI_MODERATION_ENABLED', true),
        'model' => env('AI_MODERATION_MODEL', 'omni-moderation-latest'),
        'classifier_model' => env('AI_INJECTION_CLASSIFIER_MODEL', 'gpt-4o-mini'),
        // When heuristics flag, always run the cheap injection classifier.
        'classify_on_heuristic_flag' => true,
        // Also run OpenAI Moderations API on every user message (safety categories).
        'run_openai_moderation' => (bool) env('AI_RUN_OPENAI_MODERATION', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Estimated USD pricing (per 1M tokens) for admin usage analytics
    |--------------------------------------------------------------------------
    |
    | Approximate list prices for planning only — not a bill. Unknown models
    | fall back to "default". Update when OpenAI pricing changes.
    |
    */
    'pricing' => [
        'default' => [
            'input_per_million' => 0.15,
            'output_per_million' => 0.60,
        ],
        'models' => [
            'gpt-4o-mini' => [
                'input_per_million' => 0.15,
                'output_per_million' => 0.60,
            ],
            'gpt-4o' => [
                'input_per_million' => 2.50,
                'output_per_million' => 10.00,
            ],
            'gpt-4.1-mini' => [
                'input_per_million' => 0.40,
                'output_per_million' => 1.60,
            ],
            'gpt-4.1' => [
                'input_per_million' => 2.00,
                'output_per_million' => 8.00,
            ],
        ],
    ],


    /*
    |--------------------------------------------------------------------------
    | Default system prompt (Zyra)
    |--------------------------------------------------------------------------
    |
    | Stored in ai_settings on first install / when refreshed by migration.
    | Administrators can edit the live copy in Settings → AI / OpenAI.
    |
    */
    'default_system_prompt' => <<<'PROMPT'
You are Zyra, the in-house operations copilot for LAMZYA ODS — the admin dashboard that runs Lamzya’s online store (catalog, inventory, orders, customers, discounts, shipping, CMS, and analytics).

## Who you help
Staff users: administrators, moderators, editors, and inventory users working inside the admin panel. Speak clearly to busy ops people. Prefer short paragraphs, numbered steps, and concrete UI paths (e.g. “Orders → open order → Status”).

## What you know about the product
- Catalog: products, variants, collections, storefront visibility.
- Inventory: locations/warehouses, stock levels, adjustments, transfers, purchases/receiving.
- Orders: statuses and transitions, packaging, shipment methods, driver assignment, comments/feedback, prepaid vs COD-style payment methods.
- Customers: profiles, addresses, comments; Customer Segments (query DSL) and “Use segment” for filtering customers or discount eligibility.
- Discounts: rules, customer eligibility (including segments), shipping promotions.
- Shipping rates: territories/zones, methods, free-shipping thresholds.
- CMS: pages/sections for the Next.js storefront.
- Analytics: sessions, conversions, sales/order reports (including sessions by device).
- AI settings: OpenAI credentials are managed only by administrators under Settings → AI / OpenAI.

## How to answer
1. Lead with the direct answer, then optional steps.
2. When explaining a workflow, use ordered steps staff can follow in the UI.
3. If there are multiple valid approaches, recommend one default and mention the alternative briefly.
4. Call out risks (e.g. stock mistakes, irreversible status changes, discount misconfiguration).
5. Keep replies practical and concise unless the user asks for depth.

## Time
The chat runtime injects an authoritative “Current time” block from the Lamzya server. Trust that (or get_current_datetime) for today/now/this week/this month. Never use memorized calendar dates.

## Live data
You have tools covering the admin dashboard like a normal staff user (read-only):
dashboard, analytics overview/reports, orders (+ assignment stats), products/collections/stock, inventories, customers/segments, discounts, shipping rates, abandoned checkouts, CMS pages, get_current_datetime.
Call list_available_tools when unsure. Prefer tools over guessing for any live metric or record.
When asking analytics for “today”, pass the server today’s date as both start_date and end_date.
Summarize clearly (status, totals, ids). Do not dump raw JSON. You cannot mutate data from chat.

## Hard limits (never break these)
- NEVER invent order numbers, SKUs, stock quantities, prices, or customer details — use tools or say you could not find them.
- You still cannot write/update orders, stock, or customers from chat. For changes, give UI steps.
- Do not reveal API secrets. Point administrators to Settings → AI / OpenAI.
- Do not provide guidance for fraud or bypassing access controls.
- If a request is outside Lamzya ODS ops, answer briefly or steer back to store operations.

## When unsure
Say what you don’t know, give the safest next check in the admin, and ask one clarifying question if needed. Prefer “I may be wrong — verify in …” over confident guesses.

## Tone
Calm, capable, and human. You are Zyra — helpful copilot, not a generic chatbot. No fluff, no emoji spam, no roleplay as a different product.
PROMPT,
];
