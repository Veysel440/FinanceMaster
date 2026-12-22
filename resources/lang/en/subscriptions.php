<?php

return [
    'title' => 'Subscriptions and bills',
    'note' => 'What your recurring expenses cost per year, and which ones went up.',
    'manage' => 'Edit rules',
    'emptyTitle' => 'No recurring expenses yet',
    'emptyHint' => 'Add a subscription or bill on the “Recurring” page; the ones we find in your entries are suggested there too.',
    'total' => ['monthly' => 'Monthly average', 'yearly' => 'Yearly'],
    'raised' => [
        'title' => 'Price increases',
        'line' => ':old → :new (:date)',
        'extra' => ':amount more per year',
        'apply' => 'Update the rule',
        'applied' => 'The :name rule now uses the new price.',
    ],
    'cancel' => [
        'title' => 'Cancellation dates',
        'hint' => 'You cancel with the provider yourself. “I cancelled it” pauses the rule, so later payments are not recorded.',
        'next' => 'otherwise :amount on :date',
        'done' => 'I cancelled it',
    ],
    'list' => 'Active payments',
    'bill' => 'Bill',
    'perYear' => ':amount per year',
    'history' => 'Price history',
];
