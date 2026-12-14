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
        'start' => 'Balance today',
        'plannedIncome' => 'Expected income',
        'plannedExpense' => 'Expected expenses',
        'variable' => 'Daily spending',
        'variableRange' => 'between :low and :high',
        'end' => 'Forecast for :date',
        'endRange' => 'between :low and :high',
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
    'items' => [
        'title' => 'Planned items',
        'empty' => 'No recurring items are planned for this period.',
        'emptyAction' => 'Add a recurring item',
        'overdue' => 'posts today',
    ],
    'method' => [
        'title' => 'How is this calculated?',
        'body' => 'The starting point is today\'s total balance across your active accounts. Recurring items are added or subtracted on their planned day. Day-to-day spending not tied to a rule comes from the daily averages of the last three full months: the expected line uses the median month, the range uses the calmest and the busiest month.',
        'irregular' => 'Irregular income (bonuses, sales) is left out; the forecast is deliberately cautious.',
    ],
    'empty' => [
        'title' => 'Forecasts need an account',
        'hint' => 'Add an account; its balance becomes the forecast\'s starting point.',
        'action' => 'Add an account',
    ],
    'error' => 'Couldn\'t load the forecast.',
];
