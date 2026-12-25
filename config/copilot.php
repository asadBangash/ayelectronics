<?php

return [

    'enabled' => env('COPILOT_ENABLED', true),

    'provider' => env('COPILOT_PROVIDER', 'openai'),

    'api_key' => env('OPENAI_API_KEY'),

    'api_base' => env('OPENAI_API_BASE', 'https://api.openai.com/v1'),

    'model' => env('COPILOT_MODEL', 'gpt-4o-mini'),

    'max_messages_per_conversation' => (int) env('COPILOT_MAX_MESSAGES', 80),

    'max_tool_rounds' => (int) env('COPILOT_MAX_TOOL_ROUNDS', 6),

    'temperature' => (float) env('COPILOT_TEMPERATURE', 0.3),

    /*
    | Role IDs that may use the copilot (customer portal users are excluded).
    */
    'blocked_role_ids' => [5],

    'page_hints' => [
        'products.index' => [
            'module' => 'Products',
            'topic' => 'product_list',
            'summary' => 'Product list with warehouse quantity, filters, and actions.',
        ],
        'products.create' => [
            'module' => 'Products',
            'topic' => 'product_create',
            'summary' => 'Create product; use Initial Stock checkbox to set opening quantity per warehouse.',
        ],
        'purchases.create' => [
            'module' => 'Purchase',
            'topic' => 'purchase_create',
            'summary' => 'Record stock received from suppliers; increases warehouse quantity.',
        ],
        'qty_adjustment.create' => [
            'module' => 'Products',
            'topic' => 'stock_adjustment',
            'summary' => 'Manual stock increase or decrease with reason.',
        ],
        'stock-count.index' => [
            'module' => 'Products',
            'topic' => 'stock_count',
            'summary' => 'Physical stock count workflow (export, count, finalize).',
        ],
    ],

];