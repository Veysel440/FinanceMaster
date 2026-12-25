<?php

return [
    'title' => 'Stocks',
    'note' => 'Find Borsa İstanbul stocks by code or name.',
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
        'price' => 'See price',
        'priceSr' => '(:code, TradingView, new tab)',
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
    'priceNote' => 'Prices are not shown here; “See price” opens TradingView’s page, where the price may be delayed.',
];
