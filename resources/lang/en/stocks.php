<?php

return [
    'title' => 'Stocks',
    'note' => 'Find Borsa İstanbul stocks by code or name and see on the chart where the price has been. You cannot buy or sell stocks here.',
    'search' => [
        'label' => 'Search stocks',
        'placeholder' => 'THYAO or turkcell',
        'submit' => 'Search',
        'clear' => 'Clear',
    ],
    'list' => [
        'all' => 'All stocks',
        'results' => 'Results',
        'count' => ':count stock|:count stocks',
        'nameless' => 'Name not listed yet',
        'chart' => 'Open chart',
        'chartSr' => '(:code, TradingView, new tab)',
    ],
    'none' => [
        'title' => 'Nothing found for “:query”',
        'hint' => 'Names may be shortened. Try the stock code or the first word of the name.',
    ],
    'add' => [
        'text' => ':code is not listed. If it is a new public offering you can add its code; the name arrives with the next list update.',
        'submit' => 'Add :code',
        'done' => ':code added.',
        'exists' => ':code is already listed.',
        'limit' => 'You have added as many codes as you can today. Try again tomorrow.',
        'invalid' => 'A stock code starts with a letter and has 4-6 letters or digits.',
    ],
    'pending' => 'The stock list has not been fetched yet; it will be here within an hour.',
    'synced' => 'List fetched from OpenFIGI on :date.',
    'chartNote' => 'The price chart is not ours: it opens on TradingView’s page, where the price may be delayed. Not investment advice.',
    'terms' => [
        'title' => 'Stock market terms',
        'note' => 'Short explanations with examples. Not investment advice.',
        'example' => 'Example:',
        'items' => [
            ['name' => 'Support', 'text' => 'An area where buyers appeared and earlier falls stopped. It is not a firm floor and can break.', 'example' => 'If a stock fell to ₺35 three times and rose again, ₺35 counts as support.'],
            ['name' => 'Resistance', 'text' => 'An area where sellers appeared and earlier rises stopped. Once passed, it sometimes becomes new support.', 'example' => 'If a stock failed to pass ₺42 in three attempts, ₺42 is resistance.'],
            ['name' => 'Stop-loss', 'text' => 'A price you decide on in advance to sell at so the loss does not grow. You place the order with your broker; this app does not take or send orders.', 'example' => 'You bought at ₺38 and will sell at ₺33: you accept a loss of ₺5 per share.'],
            ['name' => 'Leverage', 'text' => 'Trading a larger amount than your own money. It magnifies gains and losses equally.', 'example' => '₺10,000 of your own and ₺10,000 of credit: if the stock falls 20% you lose 40%.'],
            ['name' => 'Margin call', 'text' => 'When shares bought on credit fall and your own part drops below the limit, the broker asks you to add money. If you do not, it can sell the shares.', 'example' => 'If ₺10,000 of a ₺20,000 holding is credit, your part falls from 50% to 33% when the value drops to ₺15,000.'],
            ['name' => 'Short selling', 'text' => 'Borrowing shares you do not own, selling them and buying them back later. It pays if the price falls; if it rises, there is no limit to the loss.', 'example' => 'You sold short at ₺50 and bought back at ₺60: you lost ₺10 per share.'],
            ['name' => 'Volume', 'text' => 'The value or number of shares traded in a day. With low volume it is harder to trade at the price you want.', 'example' => 'In a stock that trades ₺1 million a day, selling ₺200,000 can push the price down.'],
            ['name' => 'P/E (price to earnings)', 'text' => 'The share price divided by yearly net profit per share. It does not say cheap or expensive on its own; compare it within the same sector.', 'example' => 'With a price of ₺40 and profit of ₺5 per share, P/E is 8.'],
            ['name' => 'P/B (price to book)', 'text' => 'The market value of the company divided by the equity on its balance sheet. Below 1 means the market values the company at less than its equity.', 'example' => 'With a market value of ₺3 billion and equity of ₺2 billion, P/B is 1.5.'],
        ],
    ],
];
