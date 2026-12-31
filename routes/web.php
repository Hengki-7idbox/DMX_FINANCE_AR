<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerXmlImportController;
use App\Http\Controllers\CustomerGroupController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierXmlImportController;
use App\Http\Controllers\SupplierExcelImportController;
use App\Http\Controllers\SupplierAccurateSyncController;
use App\Http\Controllers\SupplierAccuratePushController;
use App\Http\Controllers\PaymentTermController;
use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\RecapSaleController;
use App\Http\Controllers\SalesReturnController;
use App\Http\Controllers\DetailSaleController;
use App\Http\Controllers\FakturPajakController;
use App\Http\Controllers\MappingCustomerController;
use App\Http\Controllers\MappingSupplierController;
use App\Http\Controllers\MappingAccountController;
use App\Http\Controllers\MappingJournalAccountController;
use App\Http\Controllers\MappingProductController;
use App\Http\Controllers\MappingUnitController;
use App\Http\Controllers\CoretaxItemCodeController;
use App\Http\Controllers\CoretaxKeywordController;
use App\Http\Controllers\TaxXmlExternalController;
use App\Http\Controllers\SpecialMorowaliController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\InternalPaymentController;
use App\Http\Controllers\JournalVoucherController;
use App\Http\Controllers\PelunasanDbmController;
use App\Http\Controllers\BankTransactionController;
use App\Http\Controllers\ReconciliationController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\OlahDataController;
use App\Http\Controllers\ReceiveItemController;
use App\Http\Controllers\ExternalDesktopController;
use App\Http\Controllers\ExternalReceiveItemController;
use App\Http\Controllers\ExternalPurchaseInvoiceController;

// Public Routes
Route::get('/', function () {
    return redirect()->route('login');
});

// Auth Routes
require __DIR__.'/auth.php';

// Protected Routes
Route::middleware(['auth', 'verified', 'page.access'])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    
    // Master Data
    Route::post('customers/import', [CustomerController::class, 'import'])->name('customers.import');
    Route::post('customers/sync-external', [CustomerController::class, 'syncExternal'])->name('customers.sync-external');
    Route::post('customers/import-xml/init', [CustomerXmlImportController::class, 'init'])->name('customers.import-xml.init');
    Route::post('customers/import-xml/chunk', [CustomerXmlImportController::class, 'chunk'])->name('customers.import-xml.chunk');
    Route::post('customers/import-xml/finish', [CustomerXmlImportController::class, 'finish'])->name('customers.import-xml.finish');
    Route::post('customers/import-tax-numbers', [CustomerController::class, 'importTaxNumbers'])->name('customers.import-tax-numbers');
    Route::get('customers/import/template', [CustomerController::class, 'importTemplate'])->name('customers.import.template');
    Route::delete('customers/clear', [CustomerController::class, 'clear'])->name('customers.clear');
    Route::resource('customers', CustomerController::class);
    Route::post('suppliers/import-xml/init', [SupplierXmlImportController::class, 'init'])->name('suppliers.import-xml.init');
    Route::post('suppliers/import-xml/chunk', [SupplierXmlImportController::class, 'chunk'])->name('suppliers.import-xml.chunk');
    Route::post('suppliers/import-xml/finish', [SupplierXmlImportController::class, 'finish'])->name('suppliers.import-xml.finish');
    Route::post('suppliers/import-excel/init', [SupplierExcelImportController::class, 'init'])->name('suppliers.import-excel.init');
    Route::post('suppliers/import-excel/chunk', [SupplierExcelImportController::class, 'chunk'])->name('suppliers.import-excel.chunk');
    Route::post('suppliers/import-excel/finish', [SupplierExcelImportController::class, 'finish'])->name('suppliers.import-excel.finish');
    Route::post('suppliers/sync-accurate/init', [SupplierAccurateSyncController::class, 'init'])->name('suppliers.sync-accurate.init');
    Route::post('suppliers/sync-accurate/chunk', [SupplierAccurateSyncController::class, 'chunk'])->name('suppliers.sync-accurate.chunk');
    Route::post('suppliers/sync-accurate/finish', [SupplierAccurateSyncController::class, 'finish'])->name('suppliers.sync-accurate.finish');
    Route::post('suppliers/push-accurate', [SupplierAccuratePushController::class, 'push'])->name('suppliers.push-accurate');
    Route::post('suppliers/{supplier}/push-accurate', [SupplierAccuratePushController::class, 'pushOne'])->name('suppliers.push-accurate.one');
    Route::delete('suppliers/clear', [SupplierController::class, 'clear'])->name('suppliers.clear');
    Route::resource('suppliers', SupplierController::class);
    Route::resource('customer-groups', CustomerGroupController::class);
    Route::resource('payment-terms', PaymentTermController::class);
    Route::resource('bank-accounts', BankAccountController::class);
    Route::get('recap-sales', [RecapSaleController::class, 'index'])->name('recap-sales.index');
    Route::post('recap-sales/import', [RecapSaleController::class, 'import'])->name('recap-sales.import');
    Route::delete('recap-sales/clear', [RecapSaleController::class, 'clear'])->name('recap-sales.clear');
    Route::get('retur-sales', [SalesReturnController::class, 'index'])->name('retur-sales.index');
    Route::post('retur-sales/import', [SalesReturnController::class, 'import'])->name('retur-sales.import');
    Route::get('detail-sales', [DetailSaleController::class, 'index'])->name('detail-sales.index');
    Route::get('detail-sales/pelunasan-status', [DetailSaleController::class, 'pelunasanStatus'])->name('detail-sales.pelunasan-status');
    Route::post('detail-sales/import', [DetailSaleController::class, 'import'])->name('detail-sales.import');
    Route::get('detail-sales/items/{docNumber}', [DetailSaleController::class, 'items'])->name('detail-sales.items');
    Route::delete('detail-sales/clear', [DetailSaleController::class, 'clear'])->name('detail-sales.clear');
    Route::delete('detail-sales/clear-period', [DetailSaleController::class, 'clearPeriod'])->name('detail-sales.clear-period');
    Route::post('detail-sales/export', [DetailSaleController::class, 'export'])->name('detail-sales.export');
    Route::post('detail-sales/export-xml-external', [DetailSaleController::class, 'exportXmlExternal'])->name('detail-sales.export-xml-external');
    Route::post('detail-sales/export-xml-coretax', [DetailSaleController::class, 'exportXmlCoretax'])->name('detail-sales.export-xml-coretax');
    Route::post('detail-sales/create-ext', [DetailSaleController::class, 'createExternalDoc'])->name('detail-sales.create-ext');
    Route::post('detail-sales/create-ext-external', [DetailSaleController::class, 'createExternalDocFromExternal'])->name('detail-sales.create-ext-external');
    Route::post('detail-sales/create-ext-bulk', [DetailSaleController::class, 'createExternalDocsBulk'])->name('detail-sales.create-ext-bulk');
    Route::post('detail-sales/check-ext', [DetailSaleController::class, 'checkExternalDoc'])->name('detail-sales.check-ext');
    Route::post('detail-sales/refresh-ext/prepare', [DetailSaleController::class, 'prepareRefreshExternal'])->name('detail-sales.refresh-ext.prepare');
    Route::post('detail-sales/refresh-ext/chunk', [DetailSaleController::class, 'refreshExternalChunk'])->name('detail-sales.refresh-ext.chunk');
    Route::post('detail-sales/check-ext/chunk', [DetailSaleController::class, 'checkExtChunk'])->name('detail-sales.check-ext.chunk');
    Route::post('detail-sales/create-item-unit', [DetailSaleController::class, 'createItemUnit'])->name('detail-sales.create-item-unit');
    Route::post('detail-sales/delete-ext', [DetailSaleController::class, 'deleteExternalDoc'])->name('detail-sales.delete-ext');
    Route::post('detail-sales/delete-ext-chain', [DetailSaleController::class, 'deleteExternalDocChain'])->name('detail-sales.delete-ext-chain');
    Route::put('detail-sales/faktur-pajak-status', [DetailSaleController::class, 'updateFakturPajakStatus'])->name('detail-sales.fp-status');
    Route::post('detail-sales/match-status', [DetailSaleController::class, 'matchStatus'])->name('detail-sales.match-status');
    Route::post('detail-sales/match-status-bulk', [DetailSaleController::class, 'matchStatusBulk'])->name('detail-sales.match-status-bulk');
    Route::get('faktur-pajak', [FakturPajakController::class, 'index'])->name('faktur-pajak.index');
    Route::post('faktur-pajak/import', [FakturPajakController::class, 'import'])->name('faktur-pajak.import');
    Route::delete('faktur-pajak/clear', [FakturPajakController::class, 'clear'])->name('faktur-pajak.clear');
    Route::put('faktur-pajak/reference', [FakturPajakController::class, 'updateReference'])->name('faktur-pajak.reference');
    Route::get('mapping-customers', [MappingCustomerController::class, 'index'])->name('mapping-customers.index');
    Route::get('mapping-customers/lookup', [MappingCustomerController::class, 'lookup'])->name('mapping-customers.lookup');
    Route::post('mapping-customers', [MappingCustomerController::class, 'store'])->name('mapping-customers.store');
    Route::post('mapping-customers/import', [MappingCustomerController::class, 'import'])->name('mapping-customers.import');
    Route::delete('mapping-customers/clear', [MappingCustomerController::class, 'clear'])->name('mapping-customers.clear');
    Route::put('mapping-customers/{mappingCustomer}', [MappingCustomerController::class, 'update'])->name('mapping-customers.update');
    Route::delete('mapping-customers/{mappingCustomer}', [MappingCustomerController::class, 'destroy'])->name('mapping-customers.destroy');
    Route::get('mapping-suppliers', [MappingSupplierController::class, 'index'])->name('mapping-suppliers.index');
    Route::get('mapping-suppliers/lookup', [MappingSupplierController::class, 'lookup'])->name('mapping-suppliers.lookup');
    Route::post('mapping-suppliers', [MappingSupplierController::class, 'store'])->name('mapping-suppliers.store');
    Route::post('mapping-suppliers/import', [MappingSupplierController::class, 'import'])->name('mapping-suppliers.import');
    Route::delete('mapping-suppliers/clear', [MappingSupplierController::class, 'clear'])->name('mapping-suppliers.clear');
    Route::put('mapping-suppliers/{mappingSupplier}', [MappingSupplierController::class, 'update'])->name('mapping-suppliers.update');
    Route::delete('mapping-suppliers/{mappingSupplier}', [MappingSupplierController::class, 'destroy'])->name('mapping-suppliers.destroy');
    Route::get('mapping-accounts', [MappingAccountController::class, 'index'])->name('mapping-accounts.index');
    Route::get('mapping-accounts/create', [MappingAccountController::class, 'create'])->name('mapping-accounts.create');
    Route::post('mapping-accounts', [MappingAccountController::class, 'store'])->name('mapping-accounts.store');
    Route::get('mapping-accounts/{mappingAccount}/edit', [MappingAccountController::class, 'edit'])->name('mapping-accounts.edit');
    Route::put('mapping-accounts/{mappingAccount}', [MappingAccountController::class, 'update'])->name('mapping-accounts.update');
    Route::delete('mapping-accounts/{mappingAccount}', [MappingAccountController::class, 'destroy'])->name('mapping-accounts.destroy');

    Route::get('mapping-journal-accounts', [MappingJournalAccountController::class, 'index'])->name('mapping-journal-accounts.index');
    Route::post('mapping-journal-accounts', [MappingJournalAccountController::class, 'store'])->name('mapping-journal-accounts.store');
    Route::post('mapping-journal-accounts/auto-fill', [MappingJournalAccountController::class, 'autoFill'])->name('mapping-journal-accounts.auto-fill');
    Route::put('mapping-journal-accounts/{mappingJournalAccount}', [MappingJournalAccountController::class, 'update'])->name('mapping-journal-accounts.update');
    Route::delete('mapping-journal-accounts/{mappingJournalAccount}', [MappingJournalAccountController::class, 'destroy'])->name('mapping-journal-accounts.destroy');
    Route::get('mapping-products', [MappingProductController::class, 'index'])->name('mapping-products.index');
    Route::get('mapping-products/lookup', [MappingProductController::class, 'lookup'])->name('mapping-products.lookup');
    Route::post('mapping-products', [MappingProductController::class, 'store'])->name('mapping-products.store');
    Route::post('mapping-products/import', [MappingProductController::class, 'import'])->name('mapping-products.import');
    Route::delete('mapping-products/clear', [MappingProductController::class, 'clear'])->name('mapping-products.clear');
    Route::put('mapping-products/{mappingProduct}', [MappingProductController::class, 'update'])->name('mapping-products.update');
    Route::delete('mapping-products/{mappingProduct}', [MappingProductController::class, 'destroy'])->name('mapping-products.destroy');
    Route::get('mapping-units', [MappingUnitController::class, 'index'])->name('mapping-units.index');
    Route::post('mapping-units', [MappingUnitController::class, 'store'])->name('mapping-units.store');
    Route::post('mapping-units/quick-save', [MappingUnitController::class, 'quickSave'])->name('mapping-units.quick-save');
    Route::post('mapping-units/import', [MappingUnitController::class, 'import'])->name('mapping-units.import');
    Route::delete('mapping-units/clear', [MappingUnitController::class, 'clear'])->name('mapping-units.clear');
    Route::put('mapping-units/{mappingUnit}', [MappingUnitController::class, 'update'])->name('mapping-units.update');
    Route::delete('mapping-units/{mappingUnit}', [MappingUnitController::class, 'destroy'])->name('mapping-units.destroy');
    Route::get('coretax-item-codes', [CoretaxItemCodeController::class, 'index'])->name('coretax-item-codes.index');
    Route::post('coretax-item-codes', [CoretaxItemCodeController::class, 'store'])->name('coretax-item-codes.store');
    Route::post('coretax-item-codes/import', [CoretaxItemCodeController::class, 'import'])->name('coretax-item-codes.import');
    Route::delete('coretax-item-codes/clear', [CoretaxItemCodeController::class, 'clear'])->name('coretax-item-codes.clear');
    Route::put('coretax-item-codes/{coretaxItemCode}', [CoretaxItemCodeController::class, 'update'])->name('coretax-item-codes.update');
    Route::delete('coretax-item-codes/{coretaxItemCode}', [CoretaxItemCodeController::class, 'destroy'])->name('coretax-item-codes.destroy');
    Route::get('coretax-keywords', [CoretaxKeywordController::class, 'index'])->name('coretax-keywords.index');
    Route::post('coretax-keywords', [CoretaxKeywordController::class, 'store'])->name('coretax-keywords.store');
    Route::delete('coretax-keywords/clear', [CoretaxKeywordController::class, 'clear'])->name('coretax-keywords.clear');
    Route::delete('coretax-keywords/{coretaxKeyword}', [CoretaxKeywordController::class, 'destroy'])->name('coretax-keywords.destroy');

    // Tax
    Route::get('tax/download-xml-external', [TaxXmlExternalController::class, 'index'])->name('tax.download-xml-external');
    Route::get('tax/download-xml-external/summary', [TaxXmlExternalController::class, 'summary'])->name('tax.download-xml-external.summary');
    Route::get('tax/download-xml-external/skipped-export', [TaxXmlExternalController::class, 'skippedExport'])->name('tax.download-xml-external.skipped-export');
    Route::post('tax/download-xml-external', [TaxXmlExternalController::class, 'download'])->name('tax.download-xml-external.download');

    Route::prefix('tax/special-morowali')->name('tax.special-morowali.')->group(function () {
        Route::get('/', [SpecialMorowaliController::class, 'index'])->name('index');
        Route::get('create', [SpecialMorowaliController::class, 'create'])->name('create');
        Route::post('/', [SpecialMorowaliController::class, 'store'])->name('store');
        Route::post('bulk-xml', [SpecialMorowaliController::class, 'bulkXml'])->name('bulk-xml');
        Route::get('{invoice}/edit', [SpecialMorowaliController::class, 'edit'])->name('edit');
        Route::put('{invoice}', [SpecialMorowaliController::class, 'update'])->name('update');
        Route::delete('{invoice}', [SpecialMorowaliController::class, 'destroy'])->name('destroy');
        Route::post('{invoice}/approve', [SpecialMorowaliController::class, 'approve'])->name('approve');
        Route::post('{invoice}/reopen', [SpecialMorowaliController::class, 'reopen'])->name('reopen');
        Route::post('{invoice}/nsfp', [SpecialMorowaliController::class, 'updateSerial'])->name('nsfp');
        Route::get('{invoice}/mockup', [SpecialMorowaliController::class, 'mockup'])->name('mockup');
        Route::get('{invoice}/pdf', [SpecialMorowaliController::class, 'pdf'])->name('pdf');
        Route::get('{invoice}/excel', [SpecialMorowaliController::class, 'excel'])->name('excel');
        Route::get('{invoice}/xml', [SpecialMorowaliController::class, 'xml'])->name('xml');
    });

    // Penerimaan Barang
    Route::prefix('penerimaan-barang')->name('receive-items.')->group(function () {
        Route::get('/', [ReceiveItemController::class, 'index'])->name('index');
        Route::post('import', [ReceiveItemController::class, 'store'])->name('import');
        Route::post('imports/{import}/check', [ReceiveItemController::class, 'check'])->name('check');
        Route::post('submit', [ReceiveItemController::class, 'submit'])->name('submit');
        Route::delete('imports/{import}', [ReceiveItemController::class, 'destroyImport'])->name('imports.destroy');
        Route::get('drafts/{draft}/lines', [ReceiveItemController::class, 'lines'])->name('lines');
        Route::put('drafts/{draft}', [ReceiveItemController::class, 'updateDraft'])->name('drafts.update');
        Route::put('lines/{line}', [ReceiveItemController::class, 'updateLine'])->name('lines.update');
        Route::delete('lines/{line}', [ReceiveItemController::class, 'destroyLine'])->name('lines.destroy');
        Route::post('vendors', [ReceiveItemController::class, 'vendorStore'])->name('vendors.store');
        Route::put('vendors/{vendor}', [ReceiveItemController::class, 'vendorUpdate'])->name('vendors.update');
        Route::delete('vendors/{vendor}', [ReceiveItemController::class, 'vendorDestroy'])->name('vendors.destroy');
    });

    // Olah Data
    Route::prefix('olah-data')->name('olah-data.')->group(function () {
    Route::get('perubahan-data-internal', [OlahDataController::class, 'perubahanDataInternal'])->name('perubahan-data-internal');
    Route::delete('perubahan-data-internal/clear', [OlahDataController::class, 'clearPerubahanInternal'])->name('perubahan-data-internal.clear');
    Route::delete('perubahan-data-internal/{session}', [OlahDataController::class, 'destroySession'])->name('perubahan-data-internal.destroy');
        Route::get('data-external-tidak-same', [OlahDataController::class, 'dataExternalTidakSama'])->name('data-external-tidak-sama');
        Route::get('rekonsiliasi-harian-internal', [OlahDataController::class, 'rekonsiliasiHarianInternal'])->name('rekonsiliasi-harian-internal');
        Route::put('rekonsiliasi-harian-internal/receipt', [OlahDataController::class, 'updateReceipt'])->name('rekonsiliasi-harian-internal.receipt');
        Route::put('rekonsiliasi-harian-internal/bulk-receipt', [OlahDataController::class, 'bulkUpdateReceipt'])->name('rekonsiliasi-harian-internal.bulk-receipt');
        Route::put('rekonsiliasi-harian-internal/bulk-exchange', [OlahDataController::class, 'bulkUpdateExchange'])->name('rekonsiliasi-harian-internal.bulk-exchange');
    });

    // Piutang
    Route::get('invoices/outstanding', [InvoiceController::class, 'outstanding'])->name('invoices.outstanding');
    Route::get('invoices/outstanding/export', [InvoiceController::class, 'outstandingExport'])->name('invoices.outstanding.export');
    Route::get('invoices/outstanding/template', [InvoiceController::class, 'outstandingTemplate'])
        ->name('invoices.outstanding.template');
    Route::post('invoices/outstanding/import', [InvoiceController::class, 'importOutstanding'])->name('invoices.outstanding.import');
    Route::post('invoices/outstanding/import/init', [InvoiceController::class, 'outstandingImportInit'])->name('invoices.outstanding.import.init');
    Route::post('invoices/outstanding/import/chunk', [InvoiceController::class, 'outstandingImportChunk'])->name('invoices.outstanding.import.chunk');
    Route::post('invoices/outstanding/import/finish', [InvoiceController::class, 'outstandingImportFinish'])->name('invoices.outstanding.import.finish');
    Route::post('invoices/outstanding/exception', [InvoiceController::class, 'setException'])->name('invoices.outstanding.exception');
    Route::get('invoices/anomali', [InvoiceController::class, 'anomali'])->name('invoices.anomali');
    Route::get('invoices/standard-report', [InvoiceController::class, 'standardReport'])->name('invoices.standard-report');
    Route::get('invoices/standard-report/export', [InvoiceController::class, 'standardReportExport'])->name('invoices.standard-report.export');
    Route::get('invoices/standard-report/print', [InvoiceController::class, 'standardReportPrint'])->name('invoices.standard-report.print');
    Route::get('invoices/china-report', [InvoiceController::class, 'chinaReport'])->name('invoices.china-report');
    Route::get('invoices/china-report/export', [InvoiceController::class, 'chinaReportExport'])->name('invoices.china-report.export');
    Route::get('invoices/china-report/print', [InvoiceController::class, 'chinaReportPrint'])->name('invoices.china-report.print');
    Route::get('invoices/china-report/global', [InvoiceController::class, 'chinaReportGlobal'])->name('invoices.china-report.global');
    Route::get('invoices/china-report/global/export', [InvoiceController::class, 'chinaReportGlobalExport'])->name('invoices.china-report.global.export');
    Route::resource('invoices', InvoiceController::class)->except(['show']);
    
    // Pembayaran
    // Pelunasan Finance AR (DBM) — upload XML Accurate Desktop lalu kirim ke Accurate Online.
    Route::get('pelunasan-dbm', [PelunasanDbmController::class, 'index'])->name('pelunasan-dbm.index');
    Route::post('pelunasan-dbm/upload', [PelunasanDbmController::class, 'upload'])->name('pelunasan-dbm.upload');
    Route::post('pelunasan-dbm/push', [PelunasanDbmController::class, 'push'])->name('pelunasan-dbm.push');
    Route::post('pelunasan-dbm/revert', [PelunasanDbmController::class, 'revert'])->name('pelunasan-dbm.revert');
    Route::post('pelunasan-dbm/simulate', [PelunasanDbmController::class, 'simulate'])->name('pelunasan-dbm.simulate');
    Route::post('pelunasan-dbm/journal-preview', [PelunasanDbmController::class, 'journalPreview'])->name('pelunasan-dbm.journal-preview');
    Route::post('pelunasan-dbm/journal', [PelunasanDbmController::class, 'journalStore'])->name('pelunasan-dbm.journal');
    Route::post('pelunasan-dbm/journals', [PelunasanDbmController::class, 'journalBulk'])->name('pelunasan-dbm.journal-bulk');
    Route::post('pelunasan-dbm/revalidate', [PelunasanDbmController::class, 'revalidate'])->name('pelunasan-dbm.revalidate');
    Route::post('pelunasan-dbm/delete-uploads', [PelunasanDbmController::class, 'deleteUploads'])->name('pelunasan-dbm.delete-uploads');
    Route::post('pelunasan-dbm/delete-range', [PelunasanDbmController::class, 'deleteRange'])->name('pelunasan-dbm.delete-range');
    Route::post('pelunasan-dbm/sync-status', [PelunasanDbmController::class, 'syncStatus'])->name('pelunasan-dbm.sync-status');

    // Internal
    Route::get('internal/payments', [InternalPaymentController::class, 'index'])->name('internal-payments.index');
    Route::post('internal/payments/import', [InternalPaymentController::class, 'import'])->name('internal-payments.import');
    Route::post('internal/payments/bulk-create-external', [InternalPaymentController::class, 'bulkCreateExternal'])->name('internal-payments.bulk-create-external');
    Route::post('internal/payments/bulk-revert-external', [InternalPaymentController::class, 'bulkRevertExternal'])->name('internal-payments.bulk-revert-external');
    Route::post('internal/payments/refresh-external', [InternalPaymentController::class, 'refreshExternal'])->name('internal-payments.refresh-external');
    Route::delete('internal/payments/clear-external', [InternalPaymentController::class, 'clearExternal'])->name('internal-payments.clear-external');
    Route::delete('internal/payments/clear', [InternalPaymentController::class, 'clear'])->name('internal-payments.clear');
    Route::post('internal/payments/{payment}/create-external', [InternalPaymentController::class, 'createExternal'])->name('internal-payments.create-external');
    Route::post('internal/payments/{payment}/revert-external', [InternalPaymentController::class, 'revertExternal'])->name('internal-payments.revert-external');
    Route::get('internal/payments/{payment}', [InternalPaymentController::class, 'detail'])->name('internal-payments.detail');

    // Internal - Journal Voucher (External Lama: XML Accurate Desktop)
    Route::get('internal/journal-vouchers', [JournalVoucherController::class, 'index'])->name('internal-journal-vouchers.index');
    Route::post('internal/journal-vouchers/import', [JournalVoucherController::class, 'import'])->name('internal-journal-vouchers.import');
    Route::post('internal/journal-vouchers/push', [JournalVoucherController::class, 'push'])->name('internal-journal-vouchers.push');
    Route::post('internal/journal-vouchers/revert', [JournalVoucherController::class, 'revert'])->name('internal-journal-vouchers.revert');
    Route::post('internal/journal-vouchers/refresh', [JournalVoucherController::class, 'refresh'])->name('internal-journal-vouchers.refresh');
    Route::get('internal/journal-vouchers/{voucher}', [JournalVoucherController::class, 'detail'])->name('internal-journal-vouchers.detail');

    // External Desktop
    Route::get('external-desktop/purchase-orders', [ExternalDesktopController::class, 'purchaseOrder'])->name('external-purchase-orders.index');
    Route::prefix('external-desktop/purchase-receive-items')->name('external-purchase-receive-items.')->group(function () {
        Route::get('/', [ExternalReceiveItemController::class, 'index'])->name('index');
        Route::post('upload', [ExternalReceiveItemController::class, 'upload'])->name('upload');
        Route::post('submit', [ExternalReceiveItemController::class, 'submit'])->name('submit');
        Route::post('compare-bulk', [ExternalReceiveItemController::class, 'compareBulk'])->name('compare-bulk');
        Route::post('delete-bulk', [ExternalReceiveItemController::class, 'destroyBulk'])->name('destroy-bulk');
        Route::post('{item}/compare', [ExternalReceiveItemController::class, 'compare'])->name('compare');
        Route::get('{item}/detail', [ExternalReceiveItemController::class, 'detail'])->name('detail');
        Route::delete('{item}', [ExternalReceiveItemController::class, 'destroy'])->name('destroy');
    });
    Route::prefix('external-desktop/purchase-invoices')->name('external-purchase-invoices.')->group(function () {
        Route::get('/', [ExternalPurchaseInvoiceController::class, 'index'])->name('index');
        Route::post('upload', [ExternalPurchaseInvoiceController::class, 'upload'])->name('upload');
        Route::post('submit', [ExternalPurchaseInvoiceController::class, 'submit'])->name('submit');
        Route::post('compare-bulk', [ExternalPurchaseInvoiceController::class, 'compareBulk'])->name('compare-bulk');
        Route::post('delete-bulk', [ExternalPurchaseInvoiceController::class, 'destroyBulk'])->name('destroy-bulk');
        Route::post('{item}/compare', [ExternalPurchaseInvoiceController::class, 'compare'])->name('compare');
        Route::get('{item}/detail', [ExternalPurchaseInvoiceController::class, 'detail'])->name('detail');
        Route::delete('{item}', [ExternalPurchaseInvoiceController::class, 'destroy'])->name('destroy');
    });
    Route::get('external-desktop/purchase-payments', [ExternalDesktopController::class, 'purchasePayment'])->name('external-purchase-payments.index');
    Route::get('external-desktop/journal-vouchers', [ExternalDesktopController::class, 'journalVoucher'])->name('external-journal-vouchers.index');
    Route::get('external-desktop/payments', [ExternalDesktopController::class, 'payment'])->name('external-payments.index');

    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('payments/upload', [PaymentController::class, 'uploadXml'])->name('payments.upload');
    Route::post('payments/export', [PaymentController::class, 'exportXml'])->name('payments.export');
    Route::post('payments/export-external', [PaymentController::class, 'exportExternal'])->name('payments.exportExternal');
    Route::get('payments/{invoice}/detail', [PaymentController::class, 'detail'])->name('payments.detail');
    Route::post('payments/{invoice}/pay', [PaymentController::class, 'pay'])->name('payments.pay');
    
    // Bank
    Route::get('bank-transactions/sync/info', [BankTransactionController::class, 'syncInfo'])->name('bank-transactions.sync.info');
    Route::post('bank-transactions/sync/month', [BankTransactionController::class, 'syncMonth'])->name('bank-transactions.sync.month');
    Route::get('bank-transactions/import', [BankTransactionController::class, 'importForm'])->name('bank-transactions.import');
    Route::post('bank-transactions/import/preview', [BankTransactionController::class, 'preview'])->name('bank-transactions.import.preview');
    Route::post('bank-transactions/import/store', [BankTransactionController::class, 'store'])->name('bank-transactions.import.store');
    Route::patch('bank-transactions/{bankTransaction}/fields', [BankTransactionController::class, 'updateFields'])->name('bank-transactions.fields');
    Route::resource('bank-transactions', BankTransactionController::class)->only(['index', 'show']);
    
    // Rekonsiliasi
    Route::get('reconciliations/center', [ReconciliationController::class, 'center'])->name('reconciliations.center');
    Route::post('reconciliations/match', [ReconciliationController::class, 'match'])->name('reconciliations.match');
    Route::resource('reconciliations', ReconciliationController::class)->only(['index', 'show']);
    
    // Collection
    Route::prefix('collection')->name('collection.')->group(function () {
        Route::get('/', [CollectionController::class, 'dashboard'])->name('dashboard');
        Route::get('/queue', [CollectionController::class, 'queue'])->name('queue');
        Route::post('/follow-up', [CollectionController::class, 'followUp'])->name('follow-up');
        Route::post('/whatsapp', [CollectionController::class, 'whatsapp'])->name('whatsapp');
        Route::post('/email', [CollectionController::class, 'email'])->name('email');
        Route::get('/schedule', [CollectionController::class, 'schedule'])->name('schedule');
        Route::post('/schedule', [CollectionController::class, 'storeSchedule'])->name('store-schedule');
        Route::get('/promise', [CollectionController::class, 'promise'])->name('promise');
        Route::post('/promise', [CollectionController::class, 'storePromise'])->name('store-promise');
    });
    
    // Reports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/aging', [ReportController::class, 'aging'])->name('aging');
        Route::get('/outstanding', [ReportController::class, 'outstanding'])->name('outstanding');
        Route::get('/payment', [ReportController::class, 'payment'])->name('payment');
        Route::get('/reconciliation', [ReportController::class, 'reconciliation'])->name('reconciliation');
        Route::get('/collection', [ReportController::class, 'collection'])->name('collection');
    });
    
    // System
    Route::middleware('role:super_admin')->group(function () {
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

    Route::resource('users', UserController::class)->except(['show', 'create', 'edit']);
    Route::patch('users/{user}/password', [UserController::class, 'updatePassword'])->name('users.password');
    Route::patch('users/{user}/toggle', [UserController::class, 'toggleActive'])->name('users.toggle');

    Route::post('user-groups', [UserController::class, 'storeGroup'])->name('user-groups.store');
    Route::put('user-groups/{role}', [UserController::class, 'updateGroup'])->name('user-groups.update');
    Route::patch('user-groups/{role}/toggle', [UserController::class, 'toggleGroup'])->name('user-groups.toggle');
    Route::delete('user-groups/{role}', [UserController::class, 'destroyGroup'])->name('user-groups.destroy');

    Route::put('users/access/{role}', [UserController::class, 'updateAccess'])->name('users.access.update');
    });
});
