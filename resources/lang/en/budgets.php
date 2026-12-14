<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'header' => [
        'title' => 'Budgets',
        'note' => 'A monthly limit for each category. The dashed orange line marks how much of the month has passed; if the ink is past it, spending is running ahead. You get a notification at 80% and 100%.',
    ],
    'list' => [
        'ariaLabel' => 'Budget list',
        'emptyTitle' => 'No budgets yet',
        'emptyHint' => 'Pick a category you spend on often, like groceries or entertainment, and set a monthly limit. We\'ll let you know as you get close.',
        'exceededTag' => 'Over',
        'nearTag' => 'Past 80%',
        'edit' => 'Edit',
        'editSr' => 'Edit: :name',
        'delete' => 'Delete',
        'deleteSr' => 'Delete: :name',
        'budgetFallback' => 'Budget',
        'usageLabel' => ':name usage',
        'spentOfLimit' => '<ink>:spent</ink> spent · limit :limit',
        'exceededBy' => ':amount over',
        'remaining' => ':amount left',
        'limitOnly' => 'Limit: :limit',
    ],
    'form' => [
        'titleEdit' => 'Edit budget',
        'titleNew' => 'New budget',
        'category' => 'Category',
        'categoryPlaceholder' => 'Choose a category…',
        'amount' => 'Monthly limit (:currency)',
        'amountPlaceholder' => '0.00',
        'month' => 'Month',
        'saving' => 'Saving…',
        'update' => 'Update',
        'create' => 'Set budget',
        'cancel' => 'Cancel',
    ],
    'toast' => [
        'updated' => 'Budget updated.',
        'created' => 'Budget added.',
        'updateFailed' => 'Couldn\'t update the budget.',
        'createFailed' => 'Couldn\'t add the budget.',
        'deleteConfirm' => 'Are you sure you want to delete this budget?',
        'deleted' => 'Budget deleted.',
        'deleteFailed' => 'Couldn\'t delete the budget.',
    ],
];
