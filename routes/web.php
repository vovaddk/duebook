<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceLinkController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicInvoiceController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::post('locale', [HomeController::class, 'locale'])->name('locale');

Route::middleware('throttle:public-links')->group(function () {
    Route::get('i/{token}', [PublicInvoiceController::class, 'show'])->name('public.invoice');
    Route::get('i/{token}/pdf', [PublicInvoiceController::class, 'pdf'])->name('public.invoice.pdf');
});

Route::middleware('auth')->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('invitations/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');

    // {company} is resolved in AppServiceProvider: people outside the company get a 404, and
    // every record after it in the address is then looked up in that company only.
    Route::prefix('c/{company}')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('activity', ActivityController::class)->name('activity');

        Route::put('customers/{customer}/archive', [CustomerController::class, 'archive'])->name('customers.archive');
        Route::resource('customers', CustomerController::class)->except('destroy');

        Route::post('invoices/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::get('invoices/{invoice}/credit', [CreditNoteController::class, 'create'])->name('credit-notes.create');
        Route::post('invoices/{invoice}/credit', [CreditNoteController::class, 'store'])->name('credit-notes.store');
        Route::post('invoices/{invoice}/credit/preview', [CreditNoteController::class, 'preview'])->name('credit-notes.preview');
        Route::post('invoices/{invoice}/apply-credit', [PaymentController::class, 'applyCredit'])->name('invoices.apply-credit');
        Route::post('invoices/{invoice}/links', [InvoiceLinkController::class, 'store'])->name('invoice-links.store');
        Route::delete('invoices/{invoice}/links/{link}', [InvoiceLinkController::class, 'destroy'])->name('invoice-links.destroy');
        Route::resource('invoices', InvoiceController::class);

        Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])->name('payments.refund');
        Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->name('payments.reverse');
        Route::resource('payments', PaymentController::class)->only(['index', 'create', 'store', 'show']);

        Route::get('bank', [BankController::class, 'index'])->name('bank.index');
        Route::post('bank/import', [BankController::class, 'import'])->name('bank.import');
        Route::post('bank/{transaction}/confirm', [BankController::class, 'confirm'])->name('bank.confirm');
        Route::post('bank/{transaction}/ignore', [BankController::class, 'ignore'])->name('bank.ignore');
        Route::post('bank/{transaction}/restore', [BankController::class, 'restore'])->name('bank.restore');

        Route::get('reminders', [ReminderController::class, 'index'])->name('reminders.index');
        Route::post('reminders/{reminder}/retry', [ReminderController::class, 'retry'])->name('reminders.retry');

        Route::get('settings', [CompanyController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [CompanyController::class, 'update'])->name('settings.update');
        Route::get('team', [TeamController::class, 'index'])->name('team.index');
        Route::post('team/invitations', [TeamController::class, 'invite'])->middleware('throttle:invitations')->name('team.invite');
        Route::delete('team/invitations/{invitation}', [TeamController::class, 'withdraw'])->name('team.withdraw');
        Route::put('team/{membership}', [TeamController::class, 'update'])->name('team.update');
        Route::delete('team/{membership}', [TeamController::class, 'remove'])->name('team.remove');
    });
});
