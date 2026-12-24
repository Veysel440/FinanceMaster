<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'title' => 'Cash flow',
    'note' => 'Projects how your balance will move over the coming days from your recurring income and expenses and your recent spending habits.',
    'range' => [
        'label' => 'Forecast length',
        'days' => ':days days',
    ],
    'currency' => 'Currency',
    'summary' => [
        'start' => 'Money in your accounts',
        'cardDebt' => 'Card debt of :amount leaves on its due date.',
        'cardAfter' => 'Card debt left for later: :amount; :net once it is paid too.',
        'plannedIncome' => 'Expected income',
        'plannedExpense' => 'Planned expenses',
        'variable' => 'Daily spending',
        'variableRange' => 'between :low and :high',
        'expectedExpense' => 'Expected total expenses',
        'end' => 'Forecast for :date',
        'endRange' => 'between :low and :high',
    ],
    'noAccount' => 'You have no :currency account. Your debts in this currency are shown counting down from zero: the lowest balance is the amount you need to find.',
    'history' => [
        'label' => 'History used',
        'months' => '{0} no records|{1} :count month|[2,*] :count months',
        'short' => '{0} You have no records in the last three full months, so your daily spending is unknown. The forecast contains planned items only; your real balance may be lower.|{1} Daily spending is based on :count recorded month instead of :full; the forecast is still rough.|[2,*] Daily spending is based on :count recorded months instead of :full; the forecast is still rough.',
    ],
    'warning' => [
        'negative' => 'Your balance may go negative around :date: the lowest expected balance is :amount.',
        'low' => 'Lowest point on :date: :amount.',
    ],
    'chart' => [
        'title' => 'Balance forecast',
        'expected' => 'Expected',
        'band' => 'Likely range',
        'zero' => 'Zero',
        'today' => 'Today',
        'caption' => 'Weekly balance forecast',
        'date' => 'Date',
        'low' => 'Pessimistic',
        'high' => 'Optimistic',
        'tooltip' => ':low – :high',
        'planned' => 'Planned item',
    ],
    'cards' => [
        'title' => 'Card payments',
        'estimated' => 'estimated',
    ],
    'items' => [
        'onCard' => 'by card',
        'title' => 'Planned items',
        'empty' => 'No recurring items are planned for this period.',
        'emptyAction' => 'Add a recurring item',
        'overdue' => 'posts today',
    ],
    'method' => [
        'title' => 'How is this calculated?',
        'body' => 'The starting point is the money in your active accounts today, not counting cards. Recurring items are added or subtracted on their planned day. Day-to-day spending not tied to a rule comes from the daily averages of the last three full months: the expected line uses the median month, the range uses the calmest and the busiest month.',
        'card' => 'Card spending is deducted on the statement due date, not on the day you spend. Debt on a card without a statement day counts as due today. Card debt left after the period is set aside from the safe-to-spend amount.',
        'irregular' => 'Irregular income (bonuses, sales) is left out; the forecast is deliberately cautious.',
        'limits' => 'Months with no records at all are left out. Money owed to you and recurring items of archived accounts are not included, and currencies are never converted.',
    ],
    'empty' => [
        'title' => 'Forecasts need an account',
        'hint' => 'Add an account; its balance becomes the forecast\'s starting point.',
        'action' => 'Add an account',
    ],
    'error' => 'Couldn\'t load the forecast.',
];
