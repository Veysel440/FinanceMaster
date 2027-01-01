<?php

// İş kurallarının (Action, Service) hata iletileri; web ve API aynı metni kullanır.

return [
    'twoFactor' => [
        'on' => 'Two-step verification is already on.',
        'start' => 'Start the setup first.',
        'setupCode' => 'Wrong code. Enter the current code from your app.',
        'alreadyOff' => 'Two-step verification is already off.',
        'code' => 'Wrong code.',
        'off' => 'Two-step verification is off.',
        'codeMissing' => 'The verification code is wrong or missing.',
        'busy' => 'The previous attempt is still being processed. Try again in a few seconds.',
    ],
    'goal' => [
        'contributionLinked' => 'This contribution came from automatic saving and may be linked to a transfer. Undo the automatic saving instead of deleting it.',
        'archivedContribution' => 'The goal is archived. Restore it before adding or deleting contributions.',
        'archivedReverse' => 'The goal is archived. Restore it before undoing this.',
        'archivedAutosave' => 'The goal is archived. Restore it before setting up automatic saving.',
        'runMissing' => 'The automatic saving record was not found.',
        'runReversed' => 'This automatic saving has already been undone.',
        'runEmpty' => 'Nothing was saved to the goal that month, so there is nothing to undo.',
        'runAccountArchived' => 'One of the transfer\'s accounts is archived. Restore the account before undoing this.',
        'totalMismatch' => 'The goal\'s saved amount does not match its contributions; nothing was undone.',
        'reached' => 'This goal has already been reached; automatic saving is not needed.',
        'autosaveAccount' => 'Choose an active account that is not a credit card for automatic saving.',
        'contributionZero' => 'The contribution cannot be zero.',
    ],
    'installment' => [
        'card' => 'Instalments can only be added to an active credit card.',
        'category' => 'Category not found.',
        'limit' => 'You can have at most :max active instalment plans.',
        'tooSmall' => 'The amount is too small to split into that many instalments.',
        'archivedCard' => 'An instalment on an archived card cannot be paid off.',
        'inactive' => 'This instalment plan is no longer active.',
    ],
    'recurring' => [
        'notMatching' => 'This expense does not match the waiting payment. It must be in the same account and at most five days away.',
        'limit' => 'You can have at most :max recurring rules.',
        'currency' => 'The account uses a different currency; enter a new amount in that currency too.',
        'settled' => 'This payment has since been recorded or skipped, or its rule has changed. Reload the page.',
        'archived' => 'The rule\'s account is archived. Restore the account or change the rule\'s account first.',
    ],
    'rule' => [
        'limit' => 'You can define at most :max rules.',
        'pattern' => 'The description condition must contain at least two letters (digits and punctuation are ignored).',
        'range' => 'The upper limit cannot be below the lower limit.',
    ],
    'sms' => [
        'duplicate' => 'This SMS has already been saved.',
        'stale' => 'The same record was added to this account after the preview. Nothing was saved; don\'t save it if it is the same purchase.',
        'otherAccount' => 'This recurring payment belongs to another account or type; correct the account or remove the link.',
        'noRecurring' => 'The recurring record to correct was not found in this account.',
    ],
    'transfer' => [
        'toAmount' => 'The accounts use different currencies (:from → :to). Enter the amount received too.',
        'sameCurrency' => 'Both accounts use the same currency; the amount received must equal the amount sent.',
        'accounts' => 'The accounts must be active and belong to you.',
        'autosaveLinked' => 'This transfer is linked to a goal by automatic saving. Undo the automatic saving from the goal\'s contributions.',
        'portfolioLinked' => 'This transfer is linked to a gold or currency record. Edit or delete the record in your portfolio.',
        'debtLinked' => 'This transfer is linked to a debt or loan. Edit or delete the record on the Debts page.',
        'circleLinked' => 'This transfer is linked to a savings circle round. Undo it on the Savings circles page.',
        'depositLinked' => 'This transfer is linked to a term deposit. Edit or delete it on the Term deposits page.',
    ],
    'profile' => [
        'photo' => 'The image file could not be read. Upload a JPEG or PNG.',
        'passwordSame' => 'The new password must differ from the current one.',
        'emailPassword' => 'Enter your current password to change your email address.',
        'passwordOnlyEmail' => 'The current password is only sent when changing the email address.',
    ],
];
