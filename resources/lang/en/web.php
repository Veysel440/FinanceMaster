<?php

// Messages that belong only to the Blade interface.

return [
    'meta' => [
        'description' => 'A personal finance ledger: income, spending, accounts, budgets and goals.',
    ],
    'categories' => [
        'inUse' => ':name is in use: transactions, budgets, recurring entries, instalments or rules point to it. Move them to another category first.',
        'inUseShort' => 'In use; cannot be deleted',
    ],
    'errors' => [
        'home' => 'Back to the home page',
        '403' => ['title' => 'You can\'t open this page', 'body' => 'This action isn\'t available for this account or on this server.'],
        '419' => ['title' => 'This page expired', 'body' => 'The form was open for a long time, so its security key was renewed. Go back and try again; nothing you entered was saved.'],
        '429' => ['title' => 'Slow down a little', 'body' => 'Too many attempts in a short time. Wait a minute and try again.'],
        '500' => ['title' => 'Something went wrong', 'body' => 'An unexpected error occurred and was recorded. Try again in a moment.'],
        '503' => ['title' => 'A short maintenance break', 'body' => 'The ledger is being updated. Try again in a few minutes.'],
    ],
];
