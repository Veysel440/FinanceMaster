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
    'dashboard' => [
        'otherCurrency' => ':currency accounts',
        'noSpend' => 'no spending',
        'less' => 'Less',
        'more' => 'More',
        'noExpense' => 'No expenses this month yet.',
        'trendSummary' => 'Monthly income and expense bars for the last twelve months; each month\'s amounts are in its bar description.',
    ],
    'transactions' => [
        'filteredBy' => 'Showing only this account:',
        'searchPlaceholder' => 'Description or category',
        'apply' => 'Filter',
        'dayNet' => 'Net for the day',
        'installment' => 'instalment',
        'installmentLocked' => 'This entry belongs to an instalment plan: amount, date, type and account are managed by the plan. You can change the category and description.',
        'needAccount' => 'Open an account before recording entries.',
        'amount' => 'Amount',
        'currencyHint' => 'In the account currency: :currency',
        'saveAndNew' => 'Save and add another',
    ],
    'accounts' => [
        'archived' => ':name has movements, so it was archived instead of deleted. You can reopen it below.',
        'deleted' => ':name was deleted.',
        'totals' => 'Total balance',
    ],
    'forms' => [
        'expired' => 'This form expired or arrived incomplete. Your entries are kept; submit again.',
        'inProgress' => 'This form was just sent and is being processed. Wait a moment and check the list.',
        'reused' => 'This form was already sent. Your changes are kept; submit again as a new entry.',
        'alreadySaved' => 'This entry was already saved; it was not added twice.',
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
