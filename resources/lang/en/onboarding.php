<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'eyebrow' => 'Let\'s set up your ledger',
    'title' => 'Welcome, :name',
    'titleAnonymous' => 'Welcome',
    'intro' => 'Four short steps. You can skip any of them and do it later from its page.',
    'progressLabel' => 'Setup steps',
    'stepDone' => '(done)',
    'skip' => 'Skip this step',
    'skipAll' => 'Skip setup and open the ledger',
    'continue' => 'Continue',
    'optional' => '(optional)',
    'chooseCategory' => 'Choose a category…',
    'finished' => 'Your ledger is ready.',
    'steps' => [
        'currency' => [
            'short' => 'Currency',
            'title' => 'Which currency do you keep your books in?',
            'hint' => 'Reports and budgets are calculated in this currency. You can still open accounts in other currencies.',
        ],
        'account' => [
            'short' => 'Account',
            'title' => 'Open your first account',
            'hint' => 'Where your money sits: a salary account, a wallet, a credit card. We work out the balance from your entries.',
            'existing' => '{1} You already have an account. Open another one or skip this step.|[0,*] You already have :count accounts. Open another one or skip this step.',
            'submit' => 'Open account',
        ],
        'entry' => [
            'short' => 'First entry',
            'title' => 'Write your first entry',
            'hint' => 'Something you spent or received today. It is dated today.',
            'submit' => 'Add to ledger',
        ],
        'budget' => [
            'short' => 'Budget',
            'title' => 'Set a limit for one category',
            'hint' => 'For this month. We let you know at 80% and 100% of the limit.',
            'submit' => 'Set budget and finish',
        ],
    ],
    'fields' => [
        'accountName' => 'Account name',
        'accountNamePlaceholder' => 'e.g. Salary account',
        'accountType' => 'Type',
        'openingBalance' => 'Current balance (:currency)',
        'openingBalanceHint' => 'Use a minus sign for credit card debt. Leave empty to start from zero.',
        'entryType' => 'Entry type',
        'amount' => 'Amount (:currency)',
        'category' => 'Category',
        'description' => 'Description',
        'descriptionPlaceholder' => 'e.g. Weekly groceries',
        'monthlyLimit' => 'Monthly limit (:currency)',
        'monthlyLimitHint' => 'You can change it later on the Budgets page.',
    ],
    'currencies' => [
        'TRY' => 'Turkish lira',
        'USD' => 'US dollar',
        'EUR' => 'Euro',
    ],
    'accountTypes' => [
        'bank' => 'Bank',
        'cash' => 'Cash',
        'credit_card' => 'Credit card',
        'savings' => 'Savings',
    ],
    'entryTypes' => [
        'expense' => 'Expense',
        'income' => 'Income',
    ],
    'banner' => [
        'title' => 'Your ledger is still empty',
        'body' => 'Pick a currency, open your first account and write your first entry. It takes two minutes.',
        'action' => 'Start setup',
    ],
    'errors' => [
        'generic' => 'Couldn\'t save. Check the details and try again.',
    ],
];
