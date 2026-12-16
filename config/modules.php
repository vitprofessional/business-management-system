<?php
// The one list of modules and menus (same structure as Bank Manager's ModuleRegistry).
// The home tiles, module pages, menu search and breadcrumb are all built from it.
// perm: "a|b" = any of these permissions (superAdmin sees everything); null = every logged-in user.
// palette: a .bm-c-<palette> colour from public/css/bm-modern.css. icon: Font Awesome 6 (local).
return [
    [
        'slug' => 'capital', 'label' => 'Capital & Cash', 'icon' => 'fa-scale-balanced', 'palette' => 'finance',
        'description' => 'Total business capital (bank + mobile + cash in hand − client payables) and the daily cash in hand.',
        'items' => [
            ['label' => 'Daily Closing', 'hint' => 'The whole day at a glance', 'route' => 'closing.index', 'icon' => 'fa-clipboard-check', 'palette' => 'finance', 'perm' => 'reports.capital'],
            ['label' => 'Capital Account', 'hint' => 'Total business capital', 'route' => 'reports.capitalAccount', 'icon' => 'fa-scale-balanced', 'palette' => 'finance', 'perm' => 'reports.capital'],
            ['label' => 'Cash in Hand', 'hint' => 'Daily cash calculator', 'route' => 'mobile.cashCalculator', 'icon' => 'fa-calculator', 'palette' => 'attendance', 'perm' => 'mobile.manage'],
            ['label' => 'Income & Expense', 'hint' => 'Rent, salary, bills, other income', 'route' => 'expenses.index', 'icon' => 'fa-receipt', 'palette' => 'result', 'perm' => 'expenses.manage'],
        ],
    ],
    [
        'slug' => 'investors', 'label' => 'Investors', 'icon' => 'fa-hand-holding-dollar', 'palette' => 'finance',
        'description' => 'People whose money runs the business: their capital, yearly profit % (paid monthly into a reserve) and the profit reserve.',
        'items' => [
            ['label' => 'Investors', 'hint' => 'Capital & monthly profit', 'route' => 'investors.index', 'icon' => 'fa-hand-holding-dollar', 'palette' => 'finance', 'perm' => 'investors.manage', 'active' => ['investors.index', 'investors.show']],
        ],
    ],
    [
        'slug' => 'clients', 'label' => 'Clients & Transactions', 'icon' => 'fa-users', 'palette' => 'student',
        'description' => 'Client list, their credit/debit transactions and transaction sources.',
        'items' => [
            ['label' => 'Add Transaction', 'hint' => 'Record a credit or debit', 'route' => 'transactionCreation', 'icon' => 'fa-circle-plus', 'palette' => 'finance', 'perm' => 'transactions.create', 'active' => ['transactionCreation', 'transactionEdit']],
            ['label' => 'Transactions', 'hint' => 'All client transactions', 'route' => 'transactionList', 'icon' => 'fa-right-left', 'palette' => 'student', 'perm' => 'transactions.view|transactions.create'],
            ['label' => 'Clients', 'hint' => 'Client list & balances', 'route' => 'clientCreation', 'icon' => 'fa-address-book', 'palette' => 'academic', 'perm' => 'clients.manage', 'active' => ['clientCreation', 'clientEdit']],
            ['label' => 'Sources', 'hint' => 'Transaction sources', 'route' => 'sourceView', 'icon' => 'fa-tags', 'palette' => 'teacher', 'perm' => 'source.manage', 'active' => ['sourceView', 'sourceEdit']],
        ],
    ],
    [
        'slug' => 'bank', 'label' => 'Bank', 'icon' => 'fa-building-columns', 'palette' => 'academic',
        'description' => 'Bank accounts, deposits and withdrawals, and the list of banks.',
        'items' => [
            ['label' => 'Add Bank Transaction', 'hint' => 'Deposit or withdrawal', 'route' => 'bankTransactionCreation', 'icon' => 'fa-money-bill-transfer', 'palette' => 'finance', 'perm' => 'bank.transactions.create', 'active' => ['bankTransactionCreation', 'bankTransactionEdit']],
            ['label' => 'Bank Transactions', 'hint' => 'All bank transactions', 'route' => 'bankTransactionList', 'icon' => 'fa-list-check', 'palette' => 'academic', 'perm' => 'bank.transactions.view|bank.transactions.create'],
            ['label' => 'Bank Profit', 'hint' => 'The day\'s bank profit', 'route' => 'bankProfit.index', 'icon' => 'fa-coins', 'palette' => 'result', 'perm' => 'bank.profit'],
            ['label' => 'Bank Accounts', 'hint' => 'Accounts & balances', 'route' => 'bankAccountCreationView', 'icon' => 'fa-wallet', 'palette' => 'student', 'perm' => 'bank.accounts|bank.manage', 'active' => ['bankAccountCreationView', 'bankAccountEdit']],
            ['label' => 'Bank Names', 'hint' => 'List of banks', 'route' => 'bankManageView', 'icon' => 'fa-building', 'palette' => 'people', 'perm' => 'bank.manage', 'active' => ['bankManageView', 'bankManageEdit']],
        ],
    ],
    [
        'slug' => 'mobile', 'label' => 'Mobile Banking', 'icon' => 'fa-mobile-screen-button', 'palette' => 'staff',
        'description' => 'Daily balance and profit of bKash/Nagad/Rocket numbers, and the provider list.',
        'items' => [
            ['label' => 'Mobile Banking', 'hint' => 'Daily balance per number', 'route' => 'mobile.index', 'icon' => 'fa-mobile-screen-button', 'palette' => 'staff', 'perm' => 'mobile.manage'],
            ['label' => 'Providers', 'hint' => 'bKash, Nagad, Rocket…', 'route' => 'mobile.providers.index', 'icon' => 'fa-tower-cell', 'palette' => 'website', 'perm' => 'mobile.manage'],
        ],
    ],
    [
        'slug' => 'reports', 'label' => 'Reports', 'icon' => 'fa-chart-column', 'palette' => 'result',
        'description' => 'Client and bank transaction reports (Excel/PDF), and a log of who changed what.',
        'items' => [
            ['label' => 'Client Report', 'hint' => 'Statements & client totals', 'route' => 'reports.clientTransaction', 'icon' => 'fa-file-invoice', 'palette' => 'result', 'perm' => 'reports.client'],
            ['label' => 'Bank Report', 'hint' => 'Statements & account totals', 'route' => 'reports.bankTransaction', 'icon' => 'fa-file-lines', 'palette' => 'academic', 'perm' => 'reports.bank'],
            ['label' => 'Activity Log', 'hint' => 'Who changed what', 'route' => 'activity.index', 'icon' => 'fa-clock-rotate-left', 'palette' => 'people', 'perm' => 'activity.view'],
        ],
    ],
    [
        'slug' => 'settings', 'label' => 'Settings & Users', 'icon' => 'fa-gear', 'palette' => 'system',
        'description' => 'Businesses, users and permissions, app settings and your profile.',
        'items' => [
            ['label' => 'Businesses', 'hint' => 'Switch or add a business', 'route' => 'business.index', 'icon' => 'fa-store', 'palette' => 'finance', 'perm' => null],
            ['label' => 'Users', 'hint' => 'Users & permissions', 'route' => 'admin.users.index', 'icon' => 'fa-user-shield', 'palette' => 'academic', 'perm' => 'admin.users', 'active' => ['admin.users.index', 'admin.users.create', 'admin.users.edit', 'admin.users.permissions']],
            ['label' => 'Settings', 'hint' => 'Name, logo & options', 'route' => 'settings.index', 'icon' => 'fa-sliders', 'palette' => 'system', 'perm' => 'settings.manage'],
            ['label' => 'My Profile', 'hint' => 'Profile & password', 'route' => 'profile.show', 'icon' => 'fa-id-badge', 'palette' => 'website', 'perm' => null],
        ],
    ],
];
