<?php

return [
    'reversal_of' => 'Reversal of :number',
    'rounding_memo' => 'Currency rounding difference',
    'errors' => [
        'invalid_account' => 'You cannot post to ":account". Make sure it is a non-archived sub-account in the same currency.',
        'party_required' => 'The ":account" account needs a person or organization.',
        'period_closed' => ':period is closed. :people can reopen it.',
        'missing_rate' => 'There is no :from to :to exchange rate for :date. Add the rate first.',
        'unbalanced' => 'The entry is not balanced. Difference: :difference.',
        'already_reversed' => 'This entry was already reversed.',
        'immutable' => 'Posted entries cannot be changed or deleted. Use a reversal.',
        'base_currency_locked' => 'The base currency cannot change after entries are posted.',
        'party_has_history' => 'This person or organization has financial history, so it can only be archived.',
        'account_has_lines' => 'This account has entries, so it can only be archived.',
        'account_in_use' => 'This account backs a category or a money account, so it is removed from that screen.',
    ],
];
