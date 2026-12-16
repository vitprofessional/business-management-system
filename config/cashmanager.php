<?php

return [
    // How Capital Account counts cash-in-hand from the cash calculator records:
    //   'running' = all credit - debit records up to today (a running cash balance)
    //   'today'   = only today's credit - debit (same as the cash calculator screen)
    'capital_cash_mode' => env('CAPITAL_CASH_MODE', 'today'),
];
