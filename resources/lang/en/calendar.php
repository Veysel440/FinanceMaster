<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'title' => 'Calendar',
    'note' => 'Actual income and expenses, upcoming recurring items, card installments and payment due dates at a glance.',
    'nav' => [
        'previous' => 'Previous month',
        'next' => 'Next month',
        'today' => 'Today',
    ],
    'summary' => [
        'income' => 'Income',
        'expense' => 'Expenses',
        'plannedIncome' => 'Expected income',
        'plannedExpense' => 'Expected expenses',
        'label' => ':month summary',
    ],
    'grid' => [
        'label' => ':month calendar',
        'today' => 'today',
        'more' => '+:count more',
        'dayLabel' => ':date: :details',
        'nothing' => 'nothing recorded',
        'income' => 'income :amount',
        'expense' => 'expenses :amount',
        'events' => '{1} :count planned event|[0,*] :count planned events',
    ],
    'legend' => [
        'income' => 'Income',
        'expense' => 'Expenses',
        'planned' => 'Planned',
        'goal' => 'Goal deadline',
        'cardDue' => 'Card payment due',
    ],
    'day' => [
        'actual' => 'Actual',
        'planned' => 'Planned',
        'empty' => 'Nothing recorded or planned for this day.',
        'income' => 'Income',
        'expense' => 'Expenses',
        'recurring' => 'Recurring',
        'goalDeadline' => 'Goal deadline',
        'cancelBy' => 'Last day to cancel',
        'remaining' => ':amount to go',
        'goalDone' => 'Goal reached',
        'manageRules' => 'Recurring items',
        'seeGoals' => 'Goals',
        'installment' => 'Installment',
        'loan' => 'Loan payment',
        'debt' => 'Debt to repay',
        'receivable' => 'Money owed to you',
        'cardDue' => 'Card payment due',
        'seeCards' => 'Cards',
    ],
    'error' => 'Couldn\'t load the calendar.',
];
