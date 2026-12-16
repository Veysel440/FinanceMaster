<?php

return [
    'title' => 'Rates',
    'note' => 'The latest prices for gold, the dollar and the euro. The page refreshes itself while open.',
    'dashboardTitle' => 'Gold and currencies',
    'empty' => 'Prices have not been fetched yet. Check back in a few minutes.',
    'disclaimer' => 'Prices are for information only and are not investment advice. Jewellers and banks may quote different prices.',
    'sellNote' => 'Selling price',
    'updated' => 'Last updated',
    'stale' => 'Prices cannot be updated right now.',
    'columns' => ['name' => 'Name', 'buy' => 'Buy', 'sell' => 'Sell', 'change' => 'Daily'],
    'symbols' => ['gold' => 'Gold (gram)', 'usd' => 'Dollar', 'eur' => 'Euro'],
    'tcmb' => 'Central Bank of Türkiye',
    'change' => [
        'up' => 'up :value today',
        'down' => 'down :value today',
        'flat' => 'unchanged today',
        'unknown' => 'daily change unknown',
    ],
];
