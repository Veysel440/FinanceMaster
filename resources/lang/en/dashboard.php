<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'newEntry' => 'New entry',
    'summary' => [
        'ariaLabel' => 'This month at a glance',
        'monthNet' => 'Income − expenses, :range',
        'monthNetNamed' => ':name, income − expenses, :range',
        'income' => 'Income',
        'expense' => 'Expenses',
    ],
    'story' => [
        'empty' => 'No entries this month yet. Add your first income or expense and the story starts here.',
        'flow' => 'It\'s day :day of the month. <b>:income</b> came in, <b>:expense</b> went out.',
        'flowWithTop' => 'It\'s day :day of the month. <b>:income</b> came in, <b>:expense</b> went out; the biggest item is <b>:category</b>.',
        'savingRate' => 'You\'re keeping :rate% of your income so far.',
        'exceeded' => 'Over budget: :categories.',
    ],
    'daily' => [
        'title' => 'Daily spending',
    ],
    'budgets' => [
        'title' => 'Budgets',
        'all' => 'All',
        'empty' => 'No budgets for this month. <link>Set a limit for a category</link> and we\'ll let you know when you get close.',
        'fallbackName' => 'Budget',
        'usageLabel' => ':category usage',
        'legend' => 'Dashed line: how much time has passed. If the ink passes it, spending is running fast.',
    ],
    'recent' => [
        'title' => 'Recent entries',
        'ledger' => 'Ledger',
        'empty' => 'No entries yet.',
    ],
    'whereItWent' => [
        'title' => 'Where it went',
        'thisMonth' => 'This month',
    ],
    'trend' => [
        'title' => 'Last 12 months',
    ],
    'today' => [
        'title' => 'Today',
        'usable' => 'Usable balance',
        'days' => 'Days until income',
        'daysPeriod' => 'Days left in the plan',
        'daily' => 'Daily spending limit',
        'critical' => 'Money may run short on :date',
        'next' => 'Next payment',
        'noPayment' => 'No planned payment in this period',
        'needs_period' => 'Your next income is not known; choose a day and your daily limit is worked out.',
        'needs_period_action' => 'Set up the spending plan',
        'no_account' => 'The spending plan needs a bank or cash account in your main currency.',
        'no_account_action' => 'Add an account',
        'healthMissing' => 'There are not enough records yet for an overall score.',
        'healthAction' => 'See the components',
        'fundCovers' => 'Covers essential expenses for :months months and :days days.',
        'fundMasked' => 'The duration is hidden.',
        'fundMissing' => 'Your monthly essential expense is needed to see how long the fund lasts.',
        'fundAction' => 'See the fund',
        'insight' => 'Top insight',
        'insightNone' => 'Nothing stands out right now.',
        'insightStale' => 'No up-to-date insight; it is calculated when you open the page.',
        'insightAction' => 'All insights',
    ],
];
