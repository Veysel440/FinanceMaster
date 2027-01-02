<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'header' => [
        'title' => 'Settings',
        'note' => 'Choose how amounts and dates are written.',
    ],
    'currency' => [
        'label' => 'Currency',
        'TRY' => 'Turkish lira (TRY)',
        'USD' => 'US dollar (USD)',
        'EUR' => 'Euro (EUR)',
    ],
    'locale' => [
        'label' => 'Number and date format',
        'tr' => 'Türkçe (1.299,99 ₺ · 3 Ara 2026)',
        'en' => 'English (₺1,299.99 · Dec 3, 2026)',
    ],
    'reminder' => [
        'label' => 'Payment reminder',
        'off' => 'Off',
        'days' => '{1} :count day before|[0,*] :count days before',
        'note' => 'Email and notification for card due dates, recurring expenses, savings circles, term deposits, a change in your connected net salary, vehicle tax and return deadlines; once each. Warranty ends and vehicle inspection and insurance dates are reminded 30 days ahead, your zakat day 15, lease renewals 35.',
    ],
    'spending' => [
        'label' => 'Unusual spending alert',
        'note' => 'Get notified when an expense is far above what you usually spend in that category. Recurring items and installments don\'t count.',
    ],
    'inflationNotifications' => [
        'label' => 'Monthly inflation notice',
        'note' => 'Each month, when new CPI figures are published, you get your inflation based on your own spending compared with the official rate.',
    ],
    'recurringSuggestions' => [
        'label' => 'Recurring item suggestions',
        'note' => 'When an entry repeats regularly, like a subscription, bill or salary, you get a notification offering to add it as a recurring item.',
    ],
    'theme' => [
        'legend' => 'Theme',
        'light' => [
            'label' => 'Light',
            'note' => 'Paper',
        ],
        'dark' => [
            'label' => 'Dark',
            'note' => 'Night ledger',
        ],
        'system' => [
            'label' => 'System',
            'note' => 'Match device',
        ],
    ],
    'saving' => 'Saving…',
    'save' => 'Save settings',
    'saved' => 'Settings saved.',
    'saveFailed' => 'Couldn\'t save settings.',
];
