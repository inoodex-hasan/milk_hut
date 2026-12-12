<?php

use App\Http\Controllers\BrandController;
use App\Http\Controllers\ChartOfAccountController;
use App\Http\Controllers\CustomerDueController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryChallanController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FinancialAccountController;
use App\Http\Controllers\FinancialReportController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\JournalEntryController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PdfDocumentController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductReturnController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\ServiceTicketController;
use App\Http\Controllers\TeamMemberController;
use App\Http\Controllers\TenantSettingsController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\VendorDueController;
use App\Http\Controllers\RemoteSaleController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarrantyController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
})->name('home');

Route::view('/terms', 'terms')->name('terms.show');
Route::view('/privacy', 'privacy')->name('policy.show');

// Password Reset via Phone SMS OTP (and Email)
Route::get('/forgot-password', [ForgotPasswordController::class, 'showRequestForm'])->middleware('guest')->name('password.request');
Route::post('/forgot-password/phone', [ForgotPasswordController::class, 'sendOtp'])->middleware(['guest', 'throttle:5,1'])->name('password.phone');
Route::get('/verify-reset-otp', [ForgotPasswordController::class, 'showResetPhoneForm'])->middleware('guest')->name('password.reset.phone');
Route::post('/verify-reset-otp', [ForgotPasswordController::class, 'resetWithPhone'])->middleware('guest')->name('password.update.phone');
Route::post('/verify-reset-otp/resend', [ForgotPasswordController::class, 'resendResetOtp'])->middleware(['guest', 'throttle:3,1'])->name('password.reset.phone.resend');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
    Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
    Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy'])->name('warehouses.destroy');
    Route::post('/warehouses/{warehouse}/set-default', [WarehouseController::class, 'setDefault'])->name('warehouses.set-default');
    Route::get('/warehouses/{warehouse}/inspect', [WarehouseController::class, 'inspect'])->name('warehouses.inspect');

    // Dedicated Real-Time Inventory & Stock Balances
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
    Route::post('/inventory/transfer', [InventoryController::class, 'transfer'])->name('inventory.transfer');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import');

    // Category aliases for backward-compatibility with quick-add modals and tests
    Route::post('/products/categories', [ProductCategoryController::class, 'store'])->name('products.categories.store');
    Route::put('/products/categories/{category}', [ProductCategoryController::class, 'update'])->name('products.categories.update');
    Route::delete('/products/categories/{category}', [ProductCategoryController::class, 'destroy'])->name('products.categories.destroy');

    // Brand aliases for backward-compatibility with quick-add modals and tests
    Route::post('/products/brands', [BrandController::class, 'store'])->name('products.brands.store');
    Route::put('/products/brands/{brand}', [BrandController::class, 'update'])->name('products.brands.update');
    Route::delete('/products/brands/{brand}', [BrandController::class, 'destroy'])->name('products.brands.destroy');

    Route::get('/products/lookup-barcode', [ProductController::class, 'lookupBarcode'])->name('products.lookup-barcode');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::post('/products/{product}', [ProductController::class, 'update'])->name('products.update.post');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    Route::get('/products/{product}/inspect', [ProductController::class, 'inspectStock'])->name('products.inspect');

    // Categories Management & Dedicated Page
    Route::get('/categories', [ProductCategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [ProductCategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [ProductCategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [ProductCategoryController::class, 'destroy'])->name('categories.destroy');

    // Brands Management & Dedicated Page
    Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
    Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
    Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
    Route::delete('/brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');
    // Vendors & Procurement Partners
    Route::get('/vendors', [VendorController::class, 'index'])->name('vendors.index');
    Route::post('/vendors', [VendorController::class, 'store'])->name('vendors.store');
    Route::put('/vendors/{vendor}', [VendorController::class, 'update'])->name('vendors.update');
    Route::post('/vendors/{vendor}/toggle-active', [VendorController::class, 'toggleActive'])->name('vendors.toggle-active');
    Route::delete('/vendors/{vendor}', [VendorController::class, 'destroy'])->name('vendors.destroy');

    // Purchase Orders & Inbound Stock
    Route::get('/purchases', [PurchaseOrderController::class, 'index'])->name('purchases.index');
    Route::get('/purchases/create', [PurchaseOrderController::class, 'create'])->name('purchases.create');
    Route::post('/purchases', [PurchaseOrderController::class, 'store'])->name('purchases.store');
    Route::get('/purchases/{order}/edit', [PurchaseOrderController::class, 'edit'])->name('purchases.edit');
    Route::put('/purchases/{order}', [PurchaseOrderController::class, 'update'])->name('purchases.update');
    Route::post('/purchases/{order}/mark-ordered', [PurchaseOrderController::class, 'markOrdered'])->name('purchases.mark-ordered');
    Route::post('/purchases/{order}/receive', [PurchaseOrderController::class, 'receive'])->name('purchases.receive');
    Route::post('/purchases/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchases.cancel');
    Route::post('/purchases/{order}/close', [PurchaseOrderController::class, 'close'])->name('purchases.close');
    Route::post('/purchases/{order}/pay', [PurchaseOrderController::class, 'pay'])->name('purchases.pay');

    // Vendor Dues & Payables
    Route::get('/vendor-dues', [VendorDueController::class, 'index'])->name('vendor-dues.index');
    Route::post('/vendor-dues/pay', [VendorDueController::class, 'pay'])->name('vendor-dues.pay');

    // Outbound Sales & POS
    Route::get('/sales', [SalesOrderController::class, 'index'])->name('sales.index');
    Route::get('/sales/create', [SalesOrderController::class, 'create'])->name('sales.create');
    Route::post('/sales', [SalesOrderController::class, 'store'])->name('sales.store');
    Route::post('/sales/{order}/confirm', [SalesOrderController::class, 'confirm'])->name('sales.confirm');
    Route::post('/sales/{order}/dispatch', [SalesOrderController::class, 'dispatchOrder'])->name('sales.dispatch');
    Route::post('/sales/{order}/complete', [SalesOrderController::class, 'complete'])->name('sales.complete');
    Route::post('/sales/{order}/cancel', [SalesOrderController::class, 'cancel'])->name('sales.cancel');
    Route::post('/sales/{order}/pay', [SalesOrderController::class, 'pay'])->name('sales.pay');

    // Remote (Manual) Sales — Central Admin creates, outlet fulfils
    Route::get('/remote-sales', [RemoteSaleController::class, 'index'])->name('remote-sales.index');
    Route::get('/remote-sales/create', [RemoteSaleController::class, 'create'])->name('remote-sales.create');
    Route::post('/remote-sales', [RemoteSaleController::class, 'store'])->name('remote-sales.store');
    Route::get('/remote-sales/suggest-outlets', [RemoteSaleController::class, 'suggestOutlets'])->name('remote-sales.suggest');
    Route::get('/remote-sales/{order}', [RemoteSaleController::class, 'show'])->name('remote-sales.show');
    Route::post('/remote-sales/{order}/accept', [RemoteSaleController::class, 'accept'])->name('remote-sales.accept');
    Route::post('/remote-sales/{order}/reject', [RemoteSaleController::class, 'reject'])->name('remote-sales.reject');
    Route::post('/remote-sales/{order}/reassign', [RemoteSaleController::class, 'reassign'])->name('remote-sales.reassign');
    Route::post('/remote-sales/{order}/assign-rider', [RemoteSaleController::class, 'assignRider'])->name('remote-sales.assign-rider');
    Route::post('/remote-sales/{order}/handover', [RemoteSaleController::class, 'handover'])->name('remote-sales.handover');
    Route::post('/remote-sales/{order}/delivered', [RemoteSaleController::class, 'delivered'])->name('remote-sales.delivered');
    Route::post('/remote-sales/{order}/fail-delivery', [RemoteSaleController::class, 'failDelivery'])->name('remote-sales.fail');
    Route::post('/remote-sales/{order}/restock-failed', [RemoteSaleController::class, 'restockFailed'])->name('remote-sales.restock');
    Route::get('/cod-register', [RemoteSaleController::class, 'codRegister'])->name('cod-register.index');
    Route::post('/remote-sales/{order}/verify-cash', [RemoteSaleController::class, 'verifyCash'])->name('remote-sales.verify-cash');
    Route::post('/remote-sales/{order}/cancel', [RemoteSaleController::class, 'cancel'])->name('remote-sales.cancel');
    Route::get('/outlet-orders', [RemoteSaleController::class, 'outletInbox'])->name('outlet-orders.index');

    // Inter-Outlet Stock Transfers
    Route::get('/stock-transfers', [StockTransferController::class, 'index'])->name('stock-transfers.index');
    Route::get('/stock-transfers/create', [StockTransferController::class, 'create'])->name('stock-transfers.create');
    Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('stock-transfers.store');
    Route::get('/stock-transfers/{transfer}', [StockTransferController::class, 'show'])->name('stock-transfers.show');
    Route::post('/stock-transfers/{transfer}/approve', [StockTransferController::class, 'approve'])->name('stock-transfers.approve');
    Route::post('/stock-transfers/{transfer}/reject', [StockTransferController::class, 'reject'])->name('stock-transfers.reject');
    Route::post('/stock-transfers/{transfer}/dispatch', [StockTransferController::class, 'dispatch'])->name('stock-transfers.dispatch');
    Route::post('/stock-transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('stock-transfers.receive');
    Route::post('/stock-transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('stock-transfers.cancel');

    // Point of Sale (POS) Terminal
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('/pos/store', [PosController::class, 'store'])->name('pos.store');
    Route::post('/pos/customer/store', [PosController::class, 'storeCustomer'])->name('pos.customer.store');
    Route::get('/pos/invoice/{order?}', [PosController::class, 'invoice'])->name('pos.invoice');



    // Quotations & Estimates
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::get('/quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
    Route::post('/quotations', [QuotationController::class, 'store'])->name('quotations.store');
    Route::get('/quotations/{quotation}/edit', [QuotationController::class, 'edit'])->name('quotations.edit');
    Route::put('/quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
    Route::post('/quotations/{quotation}/convert', [QuotationController::class, 'convert'])->name('quotations.convert');
    Route::delete('/quotations/{quotation}', [QuotationController::class, 'destroy'])->name('quotations.destroy');

    // Delivery Challans & Dispatch Logistics
    Route::get('/challans', [DeliveryChallanController::class, 'index'])->name('challans.index');
    Route::get('/challans/create', [DeliveryChallanController::class, 'create'])->name('challans.create');
    Route::post('/challans', [DeliveryChallanController::class, 'store'])->name('challans.store');
    Route::get('/challans/{challan}/edit', [DeliveryChallanController::class, 'edit'])->name('challans.edit');
    Route::put('/challans/{challan}', [DeliveryChallanController::class, 'update'])->name('challans.update');
    Route::post('/challans/{challan}/deliver', [DeliveryChallanController::class, 'markDelivered'])->name('challans.deliver');
    Route::delete('/challans/{challan}', [DeliveryChallanController::class, 'destroy'])->name('challans.destroy');

    // Customer Dues & Receivables Ledger
    Route::get('/dues', [CustomerDueController::class, 'index'])->name('dues.index');
    Route::post('/dues/pay', [CustomerDueController::class, 'pay'])->name('dues.pay');
    Route::post('/dues/customer', [CustomerDueController::class, 'storeCustomer'])->name('dues.customer.store');
    Route::put('/dues/customer/{customer}', [CustomerDueController::class, 'updateCustomer'])->name('dues.customer.update');

    // Customer Returns & RMA Workflows
    Route::get('/returns', [ProductReturnController::class, 'index'])->name('returns.index');
    Route::post('/returns', [ProductReturnController::class, 'store'])->name('returns.store');
    Route::post('/returns/{return}/approve', [ProductReturnController::class, 'approve'])->name('returns.approve');
    Route::post('/returns/{return}/reject', [ProductReturnController::class, 'reject'])->name('returns.reject');
    Route::post('/returns/{return}/complete', [ProductReturnController::class, 'complete'])->name('returns.complete');

    // Serials & Warranty Center
    Route::get('/warranties', [WarrantyController::class, 'index'])->name('warranties.index');
    Route::post('/warranties/{serial}/defective', [WarrantyController::class, 'markDefective'])->name('warranties.defective');
    Route::post('/warranties/{serial}/claim', [WarrantyController::class, 'claimWarranty'])->name('warranties.claim');
    Route::get('/warranties/available-replacements/{product}', [WarrantyController::class, 'availableReplacements'])->name('warranties.available-replacements');
    Route::post('/serials/check-uniqueness', [WarrantyController::class, 'checkUniqueness'])->name('serials.check-uniqueness');

    // Workshop & Repair Service Management
    Route::get('/services', [ServiceTicketController::class, 'index'])->name('services.index');
    Route::get('/services/create', [ServiceTicketController::class, 'create'])->name('services.create');
    Route::post('/services', [ServiceTicketController::class, 'store'])->name('services.store');
    Route::get('/services/{ticket}', [ServiceTicketController::class, 'show'])->name('services.show');
    Route::get('/services/{ticket}/edit', [ServiceTicketController::class, 'edit'])->name('services.edit');
    Route::put('/services/{ticket}', [ServiceTicketController::class, 'update'])->name('services.update');
    Route::post('/services/{ticket}/parts', [ServiceTicketController::class, 'addPart'])->name('services.parts.add');
    Route::delete('/services/{ticket}/parts/{item}', [ServiceTicketController::class, 'removePart'])->name('services.parts.remove');
    Route::post('/services/{ticket}/transition', [ServiceTicketController::class, 'transitionStatus'])->name('services.transition');
    Route::post('/services/{ticket}/pay', [ServiceTicketController::class, 'recordPayment'])->name('services.pay');
    Route::delete('/services/{ticket}', [ServiceTicketController::class, 'destroy'])->name('services.destroy');

    // Project Costing & Client Billing
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::post('/projects/{project}/items', [ProjectController::class, 'addItem'])->name('projects.items.add');
    Route::delete('/projects/{project}/items/{item}', [ProjectController::class, 'removeItem'])->name('projects.items.remove');
    Route::post('/projects/{project}/costs', [ProjectController::class, 'addCost'])->name('projects.costs.add');
    Route::delete('/projects/{project}/costs/{cost}', [ProjectController::class, 'removeCost'])->name('projects.costs.remove');
    Route::post('/projects/{project}/bills', [ProjectController::class, 'createBill'])->name('projects.bills.create');
    Route::post('/projects/{project}/pay', [ProjectController::class, 'recordPayment'])->name('projects.pay');
    Route::post('/projects/{project}/transition', [ProjectController::class, 'transitionStatus'])->name('projects.transition');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    // Staff & HR Management
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');

    // Monthly Payroll & Salary Slips
    Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
    Route::post('/payroll/generate', [PayrollController::class, 'generate'])->name('payroll.generate');
    Route::post('/payroll/{payroll}/pay', [PayrollController::class, 'markPaid'])->name('payroll.pay');
    Route::delete('/payroll/{payroll}', [PayrollController::class, 'destroy'])->name('payroll.destroy');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/pdf', [ReportController::class, 'downloadPdf'])->name('reports.pdf');
    Route::get('/reports/excel', [ReportController::class, 'downloadExcel'])->name('reports.excel');

    // User & Profile Settings (Inertia SPA)
    Route::get('/user/profile', [UserProfileController::class, 'show'])->name('profile.show');

    // Tenant Company Settings & Branding
    Route::get('/settings/company', [TenantSettingsController::class, 'index'])->name('settings.company');
    Route::put('/settings/company', [TenantSettingsController::class, 'update'])->name('settings.company.update');
    Route::post('/settings/company', [TenantSettingsController::class, 'update'])->name('settings.company.update.post');
    Route::post('/settings/company/remove-invoice-bg', [TenantSettingsController::class, 'removeInvoiceBg'])->name('settings.company.remove-invoice-bg');
    Route::post('/settings/company/remove-report-bg', [TenantSettingsController::class, 'removeReportBg'])->name('settings.company.remove-report-bg');
    Route::get('/settings/company/preview-invoice-bg', [TenantSettingsController::class, 'previewInvoiceBg'])->name('settings.company.preview-invoice-bg');
    Route::get('/settings/company/preview-report-bg', [TenantSettingsController::class, 'previewReportBg'])->name('settings.company.preview-report-bg');

    // Order Custom Charges & Landed Costs
    Route::get('/settings/order-charges', [\App\Http\Controllers\OrderChargeFieldController::class, 'index'])->name('settings.order-charges.index');
    Route::post('/settings/order-charges', [\App\Http\Controllers\OrderChargeFieldController::class, 'store'])->name('settings.order-charges.store');
    Route::put('/settings/order-charges/{chargeField}', [\App\Http\Controllers\OrderChargeFieldController::class, 'update'])->name('settings.order-charges.update');
    Route::delete('/settings/order-charges/{chargeField}', [\App\Http\Controllers\OrderChargeFieldController::class, 'destroy'])->name('settings.order-charges.destroy');
    Route::post('/settings/order-charges/{chargeField}/toggle-active', [\App\Http\Controllers\OrderChargeFieldController::class, 'toggleActive'])->name('settings.order-charges.toggle-active');
    Route::get('/api/order-charges/active', [\App\Http\Controllers\OrderChargeFieldController::class, 'apiActive'])->name('api.order-charges.active');

    // Tenant Team & Roles Management (Inertia SPA)
    Route::get('/settings/team', [TeamMemberController::class, 'index'])->name('settings.team');
    Route::post('/settings/team/members', [TeamMemberController::class, 'addMember'])->name('settings.team.members.add');
    Route::put('/settings/team/members/{user}', [TeamMemberController::class, 'updateRole'])->name('settings.team.members.update');
    Route::delete('/settings/team/members/{user}', [TeamMemberController::class, 'removeMember'])->name('settings.team.members.remove');
    Route::get('/teams/{team}', [TeamMemberController::class, 'index'])->name('teams.show');
    Route::post('/settings/team/roles', [TeamMemberController::class, 'storeRole'])->name('settings.team.roles.store');
    Route::put('/settings/team/roles/{role}', [TeamMemberController::class, 'updateCustomRole'])->name('settings.team.roles.update');
    Route::delete('/settings/team/roles/{role}', [TeamMemberController::class, 'destroyRole'])->name('settings.team.roles.destroy');

    // PDF Documents Generation
    Route::get('/sales/{order}/invoice', [PdfDocumentController::class, 'salesInvoice'])->name('sales.invoice');
    Route::get('/sales/{order}/pos', [PdfDocumentController::class, 'posSlip'])->name('sales.pos');
    Route::get('/sales/{order}/receipt', [PdfDocumentController::class, 'moneyReceipt'])->name('sales.receipt');
    Route::get('/sales/{order}/cod-handover-slip', [PdfDocumentController::class, 'codHandoverSlip'])->name('sales.cod-handover-slip');
    Route::get('/sales/{order}/packing-slip', [PdfDocumentController::class, 'salesPackingSlip'])->name('sales.packing-slip');
    Route::get('/purchases/{order}/pdf', [PdfDocumentController::class, 'purchaseOrder'])->name('purchases.pdf');
    Route::get('/purchases/{order}/voucher', [PdfDocumentController::class, 'vendorVoucher'])->name('purchases.voucher');
    Route::get('/quotations/{quotation}/pdf', [PdfDocumentController::class, 'quotation'])->name('quotations.pdf');
    Route::get('/challans/{challan}/pdf', [PdfDocumentController::class, 'deliveryChallan'])->name('challans.pdf');
    Route::get('/returns/{return}/credit-note', [PdfDocumentController::class, 'creditNote'])->name('returns.credit-note');
    Route::get('/services/{ticket}/token', [PdfDocumentController::class, 'serviceToken'])->name('services.token');
    Route::get('/services/{ticket}/invoice', [PdfDocumentController::class, 'serviceInvoice'])->name('services.invoice');
    Route::get('/projects/{project}/pdf', [PdfDocumentController::class, 'projectBill'])->name('projects.pdf');
    Route::get('/payroll/{payroll}/pdf', [PdfDocumentController::class, 'salarySlip'])->name('payroll.pdf');

    // Dynamic Bank & MFS Financial Accounts
    Route::get('/accounting/bank-accounts', [FinancialAccountController::class, 'index'])->name('bank-accounts.index');
    Route::post('/accounting/bank-accounts', [FinancialAccountController::class, 'store'])->name('bank-accounts.store');
    Route::put('/accounting/bank-accounts/{account}', [FinancialAccountController::class, 'update'])->name('bank-accounts.update');
    Route::post('/accounting/bank-accounts/{account}/toggle-active', [FinancialAccountController::class, 'toggleActive'])->name('bank-accounts.toggle-active');
    Route::post('/accounting/bank-accounts/{account}/set-default', [FinancialAccountController::class, 'setDefault'])->name('bank-accounts.set-default');
    Route::delete('/accounting/bank-accounts/{account}', [FinancialAccountController::class, 'destroy'])->name('bank-accounts.destroy');

    // Daily Business Expenses & Outflows
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::post('/expense-categories', [ExpenseController::class, 'storeCategory'])->name('expense-categories.store');
    Route::delete('/expense-categories/{expenseCategory}', [ExpenseController::class, 'destroyCategory'])->name('expense-categories.destroy');

    // Double-Entry Accounting Engine
    Route::get('/accounting/accounts', [ChartOfAccountController::class, 'index'])->name('accounts.index');
    Route::post('/accounting/accounts', [ChartOfAccountController::class, 'store'])->name('accounts.store');
    Route::post('/accounting/accounts/initialize', [ChartOfAccountController::class, 'initialize'])->name('accounts.initialize');
    Route::put('/accounting/accounts/{account}', [ChartOfAccountController::class, 'update'])->name('accounts.update');
    Route::delete('/accounting/accounts/{account}', [ChartOfAccountController::class, 'destroy'])->name('accounts.destroy');

    Route::get('/accounting/journal', [JournalEntryController::class, 'index'])->name('journal.index');
    Route::get('/accounting/journal/create', [JournalEntryController::class, 'create'])->name('journal.create');
    Route::post('/accounting/journal', [JournalEntryController::class, 'store'])->name('journal.store');
    Route::get('/accounting/journal/{entry}', [JournalEntryController::class, 'show'])->name('journal.show');

    // Financial Reports
    Route::get('/accounting/reports/trial-balance', [FinancialReportController::class, 'trialBalance'])->name('reports.trial-balance');
    Route::get('/accounting/reports/profit-loss', [FinancialReportController::class, 'profitAndLoss'])->name('reports.profit-loss');
    Route::get('/accounting/reports/balance-sheet', [FinancialReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
    Route::get('/accounting/reports/general-ledger', [FinancialReportController::class, 'generalLedger'])->name('reports.general-ledger');

    // Bank Reconciliation
    Route::get('/accounting/reconciliation', [FinancialReportController::class, 'reconciliation'])->name('reconciliation.index');
    Route::post('/accounting/reconciliation', [FinancialReportController::class, 'storeReconciliation'])->name('reconciliation.store');

    // Financial Reports PDF Downloads
    Route::get('/accounting/reports/trial-balance/pdf', [PdfDocumentController::class, 'trialBalancePdf'])->name('pdf.trial-balance');
    Route::get('/accounting/reports/profit-loss/pdf', [PdfDocumentController::class, 'profitAndLossPdf'])->name('pdf.profit-loss');
    Route::get('/accounting/reports/balance-sheet/pdf', [PdfDocumentController::class, 'balanceSheetPdf'])->name('pdf.balance-sheet');
});

// Platform Super-Admin Control Plane
// Maintenance Mode Bypass Endpoints
Route::get('/maintenance-bypass/{secret}', function (string $secret) {
    $expected = \App\Models\SiteSetting::get('maintenance_bypass_secret');
    if (!empty($expected) && hash_equals((string) $expected, (string) $secret)) {
        session(['maintenance_bypassed' => true]);
        return redirect()->route('home')->with('success', 'Maintenance mode bypassed successfully.');
    }
    abort(403, 'Invalid maintenance bypass token.');
})->name('maintenance.bypass');

Route::get('/maintenance-exit-bypass', function () {
    session()->forget('maintenance_bypassed');
    return redirect()->route('home')->with('success', 'Exited maintenance bypass mode.');
})->name('maintenance.exit-bypass');

// Storage File Fallback Route (ensures public/storage files serve even when symlink is missing or unsupported)
Route::get('/storage/{path}', function ($path) {
    $basePath = realpath(storage_path('app/public'));
    $fullPath = $basePath ? realpath($basePath . DIRECTORY_SEPARATOR . $path) : false;
    if (!$fullPath || !str_starts_with($fullPath, $basePath) || !is_file($fullPath)) {
        abort(404);
    }
    return response()->file($fullPath);
})->where('path', '.*')->name('storage.fallback');

