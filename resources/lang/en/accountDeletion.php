<?php

// Public account deletion page. Menu names must match common.php and dataRights.php.

return [
    'title' => 'Delete your account',
    'intro' => 'You can delete your Finance Master account and all of its data at any time. There is a waiting period of :days days after your request, during which you can log in and change your mind.',
    'start' => 'Log in and delete',
    'web' => [
        'title' => 'On the website',
        'items' => [
            'Log in and open the Profile page.',
            'Under “Your data and account”, choose “I want to delete my account”.',
            'Enter your password and email address, then choose “Delete my account”. If two-step verification is on, a code is also required.',
        ],
    ],
    'phone' => [
        'title' => 'In the phone app',
        'items' => [
            'Open Settings from the Menu tab and tap “Your data and account”.',
            'Tap “I want to delete my account”, enter the same details and confirm.',
        ],
    ],
    'deleted' => [
        'title' => 'What is deleted?',
        'items' => [
            'Your name, email address, password, profile photo and preferences.',
            'All of your financial records: accounts, transactions, budgets, goals, debts, assets, projects and scenarios.',
            'Your notifications, open sessions, your phone’s notification address and your account’s change history.',
            'To delete only some records without closing your account, delete them one by one on their own pages.',
        ],
    ],
    'kept' => [
        'title' => 'What stays, and for how long?',
        'items' => [
            'Server logs, for at most 90 days: they may contain your IP address, browser details, user number and, for sign-in events, your email address. Amounts and descriptions are never written.',
            'If backups are enabled, encrypted backups for at most :months months. If a backup is restored, a deleted account is deleted again.',
        ],
    ],
    'help' => [
        'title' => 'Can’t log in?',
        'body' => 'You can reset your password with the “Forgot your password?” link on the login page. If you can’t reach your email either, write to the data controller to request deletion.',
    ],
];
