<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'title' => 'Your data and account',
    'password' => 'Current password',
    'cancel' => 'Cancel',
    'export' => [
        'title' => 'Download my data',
        'intro' => 'Accounts, transactions, transfers, recurring payments, budgets, goals, notifications and the audit log in one JSON file. Amounts are exact and include their currency, so you can move them to another app.',
        'start' => 'Download my data',
        'submit' => 'Download',
        'preparing' => 'Preparing…',
        'done' => 'Your data has been downloaded.',
        'failed' => 'Couldn\'t download your data.',
    ],
    'delete' => [
        'title' => 'Delete account',
        'intro' => 'Your account and all of its data will be permanently deleted. There is a waiting period first, so you can change your mind.',
        'start' => 'I want to delete my account',
        'what' => 'Your accounts, transactions, budgets, goals, notifications and audit log are permanently deleted and can\'t be recovered.',
        'grace' => 'Deletion isn\'t immediate; it happens at the end of a waiting period. The exact date is shown after your request and emailed to you. Until then you can log in and cancel.',
        'exportFirst' => 'We recommend downloading your data before deleting.',
        'code' => 'Verification or recovery code',
        'confirmLabel' => 'To confirm, type your email address: <b>:email</b>',
        'confirmMismatch' => 'The address you typed doesn\'t match your account.',
        'submit' => 'Delete my account',
        'submitting' => 'Working…',
        'scheduled' => 'Your account will be deleted on :date. You can cancel until then.',
        'failed' => 'Couldn\'t send the deletion request.',
        'pending' => 'Your account will be permanently deleted on :date. Changed your mind? You can cancel.',
    ],
    'banner' => [
        'title' => 'Your account is scheduled for deletion.',
        'body' => 'Your account and all of its data will be permanently deleted on :date.',
        'cancel' => 'Cancel deletion',
        'cancelling' => 'Cancelling…',
        'cancelled' => 'Account deletion cancelled.',
        'cancelFailed' => 'Couldn\'t cancel.',
    ],
];
