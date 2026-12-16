<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\clintController;
use App\Http\Controllers\transactionController;
use App\Http\Controllers\frontController;
use App\Http\Controllers\bankManageController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\MobileBankingController;
use App\Http\Controllers\MobileProviderController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\InvestorController;
use App\Http\Controllers\BankProfitController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ClosingController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\Admin\UserController as AdminUserController;

Route::get('/', function () {
    if (\App\Models\User::count() === 0) {
        return redirect()->route('auth.register');
    }
    return redirect()->route('login');
});

// ---------------------------------------------------------------
// Auth (guest)
// ---------------------------------------------------------------
// uploaded photos and logos (works without storage:link)
Route::get('media/{path}', [MediaController::class, 'show'])->where('path', '[A-Za-z0-9_\-]+/[A-Za-z0-9_\-.]+')->name('media.show');

Route::get('login', [AuthController::class, 'showLogin'])->name('login');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('auth.login');
Route::get('register', [AuthController::class, 'showRegister'])->name('auth.register');
Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('auth.register.post');
Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');

// ---------------------------------------------------------------
// Everything below needs login + an active business
// ---------------------------------------------------------------
Route::middleware(['auth', 'business'])->group(function () {

    // Dashboard (open to every logged-in user; login redirects here)
    Route::get('dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');
    Route::get('dashboard-view', fn () => redirect()->route('dashboard'))->name('dashboardView');
    Route::get('module/{slug}', [\App\Http\Controllers\DashboardController::class, 'module'])->name('module');

    // Profile (own account)
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('profile/update', [ProfileController::class, 'updateProfile'])->name('profile.update');
    Route::post('profile/password', [ProfileController::class, 'changePassword'])->name('profile.password');
    Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar');

    // Business management (owner checks are inside the controller;
    // left open so a user without a business can create one)
    Route::get('businesses', [BusinessController::class, 'index'])->name('business.index');
    Route::post('businesses', [BusinessController::class, 'store'])->name('business.store');
    Route::patch('businesses', [BusinessController::class, 'update'])->name('business.update');
    Route::delete('businesses', [BusinessController::class, 'destroy'])->name('business.destroy');
    Route::post('businesses/switch', [BusinessController::class, 'switch'])->name('business.switch');

    // Source
    Route::middleware('perm:source.manage')->group(function () {
        Route::get('/source', [frontController::class, 'sourceView'])->name('sourceView');
        Route::post('/save-source', [frontController::class, 'saveSource'])->name('saveSource');
        Route::get('/source-edit/{id}', [frontController::class, 'sourceEdit'])->name('sourceEdit');
        Route::post('/update-source', [frontController::class, 'updateSource'])->name('updateSource');
        Route::delete('/delete-source/{id}', [frontController::class, 'deleteSource'])->name('deleteSource');
        Route::post('/sources/bulk-delete', [frontController::class, 'bulkDeleteSources'])->name('sources.bulkDelete');
    });

    // Clients
    Route::middleware('perm:clients.manage')->group(function () {
        Route::get('/client-creation', [clintController::class, 'clientCreation'])->name('clientCreation');
        Route::post('/save-client', [clintController::class, 'saveClient'])->name('saveClient');
        Route::get('/client-edit/{id}', [clintController::class, 'clientEdit'])->name('clientEdit');
        Route::post('/update-client', [clintController::class, 'updateClient'])->name('updateClient');
        Route::delete('/delete-client/{id}', [clintController::class, 'deleteClient'])->name('deleteClient');
        Route::post('/clients/bulk-delete', [clintController::class, 'bulkDeleteClients'])->name('clients.bulkDelete');
    });

    // Client transactions
    Route::get('/transaction-list', [transactionController::class, 'transactionList'])
        ->middleware('perm:transactions.view|transactions.create')->name('transactionList');
    Route::middleware('perm:transactions.create')->group(function () {
        Route::get('/transaction-creation', [transactionController::class, 'transactionCreation'])->name('transactionCreation');
        Route::post('/save-transaction', [transactionController::class, 'saveTransaction'])->name('saveTransaction');
        Route::get('/transaction-edit/{id}', [transactionController::class, 'transactionEdit'])->name('transactionEdit');
        Route::delete('/delete-transaction/{id}', [transactionController::class, 'deleteTransaction'])->name('deleteTransaction');
        Route::post('/transactions/bulk-delete', [transactionController::class, 'bulkDeleteTransactions'])->name('transactions.bulkDelete');
    });

    // Banks (bank name / branch list)
    Route::middleware('perm:bank.manage')->group(function () {
        Route::get('/bank-manage', [bankManageController::class, 'bankManageView'])->name('bankManageView');
        Route::post('/save-bank-manage', [bankManageController::class, 'saveBankManage'])->name('saveBankManage');
        Route::get('/bank-manage-edit/{id}', [bankManageController::class, 'bankManageEdit'])->name('bankManageEdit');
        Route::post('/update-bank-manage', [bankManageController::class, 'updateBankManage'])->name('updateBankManage');
        Route::delete('/delete-bank-manage/{id}', [bankManageController::class, 'deleteBankManage'])->name('deleteBankManage');
        Route::post('/bank-manages/bulk-delete', [bankManageController::class, 'bulkDeleteBankManages'])->name('bankManages.bulkDelete');
    });

    // Bank accounts
    Route::middleware('perm:bank.accounts|bank.manage')->group(function () {
        Route::get('/bank-account-creation', [bankManageController::class, 'bankAccountCreationView'])->name('bankAccountCreationView');
        Route::post('/save-bank-account', [bankManageController::class, 'saveBankAccount'])->name('saveBankAccount');
        Route::get('/bank-account-edit/{id}', [bankManageController::class, 'bankAccountEdit'])->name('bankAccountEdit');
        Route::post('/update-bank-account', [bankManageController::class, 'updateBankAccount'])->name('updateBankAccount');
        Route::delete('/delete-bank-account/{id}', [bankManageController::class, 'deleteBankAccount'])->name('deleteBankAccount');
        Route::post('/bank-accounts/bulk-delete', [bankManageController::class, 'bulkDeleteBankAccounts'])->name('bankAccounts.bulkDelete');
    });

    // Daily bank-channel profit (typed in by hand)
    Route::middleware('perm:bank.profit')->group(function () {
        Route::get('/bank-profit', [BankProfitController::class, 'index'])->name('bankProfit.index');
        Route::post('/bank-profit', [BankProfitController::class, 'save'])->name('bankProfit.save');
        Route::delete('/bank-profit/{id}', [BankProfitController::class, 'delete'])->whereNumber('id')->name('bankProfit.delete');
    });

    // Bank transactions
    Route::get('/bank-transaction-list', [transactionController::class, 'bankTransactionList'])
        ->middleware('perm:bank.transactions.view|bank.transactions.create')->name('bankTransactionList');
    Route::middleware('perm:bank.transactions.create')->group(function () {
        Route::get('/bank-transaction', [transactionController::class, 'bankTransactionCreation'])->name('bankTransactionCreation');
        Route::post('/save-bank-transaction', [transactionController::class, 'saveBankTransaction'])->name('saveBankTransaction');
        Route::get('/bank-transaction-edit/{id}', [transactionController::class, 'bankTransactionEdit'])->name('bankTransactionEdit');
        Route::delete('/delete-bank-transaction/{id}', [transactionController::class, 'deleteBankTransaction'])->name('deleteBankTransaction');
        Route::post('/bank-transactions/bulk-delete', [transactionController::class, 'bulkDeleteBankTransactions'])->name('bankTransactions.bulkDelete');
    });

    // Reports
    Route::middleware('perm:reports.client')->group(function () {
        Route::get('reports/client-transaction', [ReportController::class, 'index'])->name('reports.clientTransaction');
        Route::get('reports/client-transaction/export', [ReportController::class, 'export'])->name('reports.clientTransaction.export');
        Route::get('reports/client-transaction/pdf', [ReportController::class, 'clientTransactionPdf'])->name('reports.clientTransaction.pdf');
    });
    Route::middleware('perm:reports.bank')->group(function () {
        Route::get('reports/bank-transaction', [ReportController::class, 'bankTransactionReport'])->name('reports.bankTransaction');
        Route::get('reports/bank-transaction/export', [ReportController::class, 'bankTransactionExport'])->name('reports.bankTransaction.export');
        Route::get('reports/bank-transaction/pdf', [ReportController::class, 'bankTransactionPdf'])->name('reports.bankTransaction.pdf');
    });
    Route::get('daily-closing', [ClosingController::class, 'index'])
        ->middleware('perm:reports.capital')->name('closing.index');
    Route::get('reports/capital-account', [ReportController::class, 'capitalAccount'])
        ->middleware('perm:reports.capital')->name('reports.capitalAccount');

    // Investors (business capital, monthly profit and the profit reserve)
    Route::middleware('perm:investors.manage')->group(function () {
        Route::get('investors', [InvestorController::class, 'index'])->name('investors.index');
        Route::post('investors', [InvestorController::class, 'store'])->name('investors.store');
        Route::post('investors/reserve-all', [InvestorController::class, 'reserveAll'])->name('investors.reserveAll');
        Route::delete('investors/entries/{entryId}', [InvestorController::class, 'deleteEntry'])->whereNumber('entryId')->name('investors.entries.delete');
        Route::get('investors/{id}', [InvestorController::class, 'show'])->whereNumber('id')->name('investors.show');
        Route::post('investors/{id}/update', [InvestorController::class, 'update'])->whereNumber('id')->name('investors.update');
        Route::delete('investors/{id}', [InvestorController::class, 'destroy'])->whereNumber('id')->name('investors.destroy');
        Route::post('investors/{id}/entries', [InvestorController::class, 'addEntry'])->whereNumber('id')->name('investors.entries.add');
        Route::post('investors/{id}/reserve', [InvestorController::class, 'reserve'])->whereNumber('id')->name('investors.reserve');
        Route::post('investors/{id}/investments', [InvestorController::class, 'addInvestment'])->whereNumber('id')->name('investors.investments.add');
        Route::post('investors/investments/{investmentId}/update', [InvestorController::class, 'updateInvestment'])->whereNumber('investmentId')->name('investors.investments.update');
        Route::delete('investors/investments/{investmentId}', [InvestorController::class, 'deleteInvestment'])->whereNumber('investmentId')->name('investors.investments.delete');
    });

    // Income & expense (rent, salary, bills, other income)
    Route::middleware('perm:expenses.manage')->group(function () {
        Route::get('income-expense', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('income-expense', [ExpenseController::class, 'save'])->name('expenses.save');
        Route::delete('income-expense/{id}', [ExpenseController::class, 'delete'])->whereNumber('id')->name('expenses.delete');
        Route::post('income-expense/categories', [ExpenseController::class, 'saveCategory'])->name('expenses.categories.save');
        Route::delete('income-expense/categories/{id}', [ExpenseController::class, 'deleteCategory'])->whereNumber('id')->name('expenses.categories.delete');
    });

    // Activity log (change history of money records)
    Route::get('activity-log', [\App\Http\Controllers\ActivityLogController::class, 'index'])
        ->middleware('perm:activity.view')->name('activity.index');

    // Site settings
    Route::middleware('perm:settings.manage')->group(function () {
        Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    // Mobile banking + cash calculator
    Route::middleware('perm:mobile.manage')->group(function () {
        Route::get('mobile-banking', [MobileBankingController::class, 'index'])->name('mobile.index');
        Route::post('mobile-banking', [MobileBankingController::class, 'store'])->name('mobile.store');
        Route::post('mobile-banking/accounts', [MobileBankingController::class, 'addAccount'])->name('mobile.accounts.add');
        Route::post('mobile-banking/accounts/update', [MobileBankingController::class, 'updateAccount'])->name('mobile.accounts.update');
        Route::delete('mobile-banking/accounts/{id}', [MobileBankingController::class, 'deleteAccount'])->name('mobile.accounts.delete');
        Route::delete('mobile-banking/entries/{id}', [MobileBankingController::class, 'deleteEntry'])->name('mobile.entries.delete');
        Route::post('mobile-banking/entries/update', [MobileBankingController::class, 'updateEntry'])->name('mobile.entries.update');
        Route::post('mobile-banking/accounts/bulk-delete', [MobileBankingController::class, 'bulkDeleteAccounts'])->name('mobile.accounts.bulkDelete');
        Route::post('mobile-banking/entries/bulk-delete', [MobileBankingController::class, 'bulkDeleteEntries'])->name('mobile.entries.bulkDelete');
        Route::get('mobile-banking/cash-calculator', [MobileBankingController::class, 'cashCalculator'])->name('mobile.cashCalculator');
        Route::post('mobile-banking/cash-records', [MobileBankingController::class, 'addCashRecord'])->name('mobile.cashRecords.add');
        Route::post('mobile-banking/cash-records/update', [MobileBankingController::class, 'updateCashRecord'])->name('mobile.cashRecords.update');
        Route::delete('mobile-banking/cash-records/{id}', [MobileBankingController::class, 'deleteCashRecord'])->name('mobile.cashRecords.delete');
        Route::post('mobile-banking/transaction-details/create', [MobileBankingController::class, 'createTransactionDetail'])->name('mobile.createTransactionDetail');
        Route::post('mobile-banking/transaction-details/update', [MobileBankingController::class, 'updateTransactionDetail'])->name('mobile.updateTransactionDetail');
        Route::delete('mobile-banking/transaction-details/{id}', [MobileBankingController::class, 'deleteTransactionDetail'])->name('mobile.deleteTransactionDetail');

        Route::get('/mobile-banking/providers', [MobileProviderController::class, 'index'])->name('mobile.providers.index');
        Route::post('/mobile-banking/providers', [MobileProviderController::class, 'store'])->name('mobile.providers.store');
        Route::post('/mobile-banking/providers/update', [MobileProviderController::class, 'update'])->name('mobile.providers.update');
        Route::delete('/mobile-banking/providers/{id}', [MobileProviderController::class, 'delete'])->name('mobile.providers.delete');
        Route::post('/mobile-banking/providers/bulk-delete', [MobileProviderController::class, 'bulkDelete'])->name('mobile.providers.bulkDelete');
        Route::post('/mobile-banking/rates', [MobileProviderController::class, 'saveRates'])->name('mobile.rates.update');
    });
});

// ---------------------------------------------------------------
// Admin: user management
// ---------------------------------------------------------------
Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('users/create', [AdminUserController::class, 'create'])->name('users.create');
        Route::post('users', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::get('users/{user}/permissions', [AdminUserController::class, 'permissions'])->name('users.permissions');
        Route::post('users/{user}/permissions', [AdminUserController::class, 'updatePermissions'])->name('users.permissions.update');
    });
