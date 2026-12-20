<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BenefitController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CashbookController;
use App\Http\Controllers\CashbookLookupController;
use App\Http\Controllers\CashbookMemberController;
use App\Http\Controllers\CertifyInvoiceController;
use App\Http\Controllers\CertifyProductController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientLogController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ComponentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EntrepreneurSettlementController;
use App\Http\Controllers\ImportationInvoiceController;
use App\Http\Controllers\ImportationMoneyBalanceController;
use App\Http\Controllers\ImportationPaymentController;
use App\Http\Controllers\ImportOperationController;
use App\Http\Controllers\ImportProformaController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MoneyReceiptPaperController;
use App\Http\Controllers\PDFController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\POSController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductCostComponentController;
use App\Http\Controllers\ProductReturnController;
use App\Http\Controllers\PushTokenController;
use App\Http\Controllers\RealLogisticsInvoiceController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesSupplierController;
use App\Http\Controllers\SalesUnpaidReminderController;
use App\Http\Controllers\SubCertifyInvoiceController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplyController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VacationController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\ZKAssignmentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::post('/auth/login', [AuthController::class, 'Login']);

// THE ULTIMATE FIX: Force rename the column via direct SQL
Route::get('/force-fix-tokens', function () {
    try {
        if (\Illuminate\Support\Facades\Schema::hasColumn('personal_access_tokens', 'tokenable')) {
            \Illuminate\Support\Facades\DB::statement(
                'ALTER TABLE personal_access_tokens CHANGE `tokenable` `tokenable_legacy` VARCHAR(255) NULL DEFAULT NULL'
            );

            return response()->json(['success' => true, 'message' => 'Column successfully renamed to tokenable_legacy. Sanctum should now work!']);
        }

        return response()->json(['success' => true, 'message' => 'Column tokenable was already renamed or does not exist.']);
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'error' => $e->getMessage()]);
    }
});

/** DEBUG AUTH */
Route::get('/test-auth', function (Request $request) {
    return response()->json([
        'user' => $request->user('sanctum'),
        'authenticated' => (bool) $request->user('sanctum'),
        'header' => $request->header('Authorization'),
    ]);
});

Route::get('/deep-debug-auth', function (Request $request) {
    $header = $request->header('Authorization');
    $tokenStr = str_replace('Bearer ', '', $header);

    if (strpos($tokenStr, '|') !== false) {
        [$id, $plainToken] = explode('|', $tokenStr, 2);
        $tokenModel = \Laravel\Sanctum\PersonalAccessToken::find($id);

        if ($tokenModel) {
            $isValid = hash_equals($tokenModel->token, hash('sha256', $plainToken));

            return response()->json([
                'token_found' => true,
                'id_match' => $id,
                'hash_valid' => $isValid,
                'tokenable_type' => $tokenModel->tokenable_type,
                'tokenable_id' => $tokenModel->tokenable_id,
                'tokenable_resolved_type' => gettype($tokenModel->tokenable),
                'tokenable_is_user' => $tokenModel->tokenable instanceof \App\Models\User,
                'user_name' => $tokenModel->tokenable ? $tokenModel->tokenable->name : 'N/A',
                'raw_token_data' => $tokenModel->toArray(),
            ]);
        }
    }

    return response()->json(['error' => 'Token not found or invalid format', 'header' => $header]);
});

Route::get('/check-db-schema', function () {
    try {
        $columns = \Illuminate\Support\Facades\DB::select('DESCRIBE personal_access_tokens');

        return response()->json([
            'success' => true,
            'columns' => $columns,
        ]);
    } catch (\Exception $e) {
        return response()->json(['success' => false, 'error' => $e->getMessage()]);
    }
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/push-token', [PushTokenController::class, 'store']);
    Route::post('/push-token/clear', [PushTokenController::class, 'clear']);
    Route::post('/whatsapp/broadcast', [WhatsAppController::class, 'broadcast'])
        ->middleware('permission:add,sales')
        ->name('whatsapp.broadcast');
    Route::get('/whatsapp/templates', [WhatsAppController::class, 'templates'])
        ->middleware('permission:add,sales')
        ->name('whatsapp.templates');

    /** USERS  */
    Route::get('/users/list', [UserController::class, 'getUsers'])->middleware('permission:list,users')->name('getUsers');
    Route::post('/users/store', [UserController::class, 'store'])->middleware('permission:add,users')->name('storeUser');
    Route::post('/users/update/{id}', [UserController::class, 'update'])->middleware('permission:edit,users')->name('updateUser');
    Route::delete('/users/delete/{id}', [UserController::class, 'delete'])->middleware('permission:delete,users')->name('deleteUser');

    /** CLIENTS  */
    Route::get('/clients/list', [ClientController::class, 'getClients'])->middleware('permission:list,clients')->name('getClients');
    Route::get('/clients/all', [ClientController::class, 'getAllClients'])->middleware('permission:list,clients')->name('getAllClients');
    Route::get('/clients/cities', [ClientController::class, 'getCities'])->middleware('permission:list,clients')->name('getClientCities');
    Route::post('/clients/store', [ClientController::class, 'store'])->middleware('permission:add,clients')->name('store');
    Route::post('/clients/import-csv', [ClientController::class, 'importCsv'])->middleware('permission:add,clients')->name('importClientsCsv');
    Route::post('/clients/update/{id}', [ClientController::class, 'update'])->middleware('permission:edit,clients')->name('update');
    Route::delete('/clients/delete/{id}', [ClientController::class, 'delete'])->middleware('permission:delete,clients')->name('delete');
    Route::get('/clients/getClientsPerCity/{id}', [ClientController::class, 'getClientsPerCity'])->middleware('permission:list,clients')->name('getClientsPerCity');

    /** PRODUCTS  */
    Route::get('/products/list', [ProductController::class, 'getProducts'])->middleware('permission:list,products')->name('getProducts');
    Route::get('/products/get/{id}', [ProductController::class, 'getProduct'])->middleware('permission:list,products')->name('getProduct');
    Route::post('/products/store', [ProductController::class, 'store'])->middleware('permission:add,products')->name('store');
    Route::post('/products/import-csv', [ProductController::class, 'importCsv'])->middleware('permission:add,products')->name('importProductsCsv');
    Route::post('/products/update/{id}', [ProductController::class, 'update'])->middleware('permission:edit,products')->name('update');
    Route::delete('/products/delete/{id}', [ProductController::class, 'delete'])->middleware('permission:delete,products')->name('delete');
    Route::get('/product-cost-components/list', [ProductCostComponentController::class, 'index'])->middleware('permission:list,products')->name('getProductCostComponents');
    Route::post('/product-cost-components/store', [ProductCostComponentController::class, 'store'])->middleware('permission:edit,products')->name('storeProductCostComponent');
    Route::post('/product-cost-components/update/{id}', [ProductCostComponentController::class, 'update'])->middleware('permission:edit,products')->name('updateProductCostComponent');
    Route::delete('/product-cost-components/delete/{id}', [ProductCostComponentController::class, 'delete'])->middleware('permission:edit,products')->name('deleteProductCostComponent');

    /** Certify Invoices */
    Route::get('/certifyInvoices/list', [CertifyInvoiceController::class, 'getInvoices'])->middleware('permission:list,certify_invoices')->name('getInvoices');
    Route::get('/certifyInvoices/summary', [CertifyInvoiceController::class, 'getSummary'])->middleware('permission:list,certify_invoices')->name('getCertifyInvoiceSummary');
    Route::get('/certifyInvoices/getInvoice/{id}', [CertifyInvoiceController::class, 'getInvoice'])->middleware('permission:list,certify_invoices')->name('getInvoice');
    Route::post('/certifyInvoices/store', [CertifyInvoiceController::class, 'store'])->middleware('permission:add,certify_invoices')->name('store');
    Route::post('/certifyInvoices/import-csv', [CertifyInvoiceController::class, 'importCsv'])->middleware('permission:add,certify_invoices')->name('importCertifyInvoiceCsv');
    Route::post('/certifyInvoices/import-media-bundle/prepare', [\App\Http\Controllers\MediaBundleUploadController::class, 'prepareBundleImport'])->middleware('permission:add,certify_invoices');
    Route::post('/certifyInvoices/import-media-bundle/chunk', [\App\Http\Controllers\MediaBundleUploadController::class, 'uploadBundleChunk'])
        ->withoutMiddleware('throttle:api')
        ->middleware(['throttle:certify-import-upload', 'permission:add,certify_invoices']);
    Route::post('/certifyInvoices/import-media-bundle/chunk/raw', [\App\Http\Controllers\MediaBundleUploadController::class, 'uploadBundleRawChunk'])
        ->withoutMiddleware('throttle:api')
        ->middleware(['throttle:certify-import-upload', 'permission:add,certify_invoices']);
    Route::post('/certifyInvoices/import-media-bundle/start', [\App\Http\Controllers\MediaBundleUploadController::class, 'startBundleImport'])->middleware('permission:add,certify_invoices');
    Route::get('/certifyInvoices/import-media-bundle/status/{operationId}', [\App\Http\Controllers\MediaBundleUploadController::class, 'bundleImportStatus'])->middleware('permission:add,certify_invoices');
    Route::post('/pos/sales/import-bundle/prepare', [\App\Http\Controllers\SalesBundleUploadController::class, 'prepareBundleImport'])->middleware('permission:add,sales');
    Route::post('/pos/sales/import-bundle/chunk', [\App\Http\Controllers\SalesBundleUploadController::class, 'uploadBundleChunk'])
        ->withoutMiddleware('throttle:api')
        ->middleware(['throttle:certify-import-upload', 'permission:add,sales']);
    Route::post('/pos/sales/import-bundle/chunk/raw', [\App\Http\Controllers\SalesBundleUploadController::class, 'uploadBundleRawChunk'])
        ->withoutMiddleware('throttle:api')
        ->middleware(['throttle:certify-import-upload', 'permission:add,sales']);
    Route::post('/pos/sales/import-bundle/start', [\App\Http\Controllers\SalesBundleUploadController::class, 'startBundleImport'])->middleware('permission:add,sales');
    Route::get('/pos/sales/import-bundle/status/{operationId}', [\App\Http\Controllers\SalesBundleUploadController::class, 'bundleImportStatus'])->middleware('permission:add,sales');
    Route::post('/certifyInvoices/import-bundle/prepare', [CertifyInvoiceController::class, 'prepareBundleImport'])->middleware('permission:add,certify_invoices')->name('prepareCertifyInvoiceBundleImport');
    Route::post('/certifyInvoices/import-bundle/chunk', [CertifyInvoiceController::class, 'uploadBundleChunk'])
        ->withoutMiddleware('throttle:api')
        ->middleware(['throttle:certify-import-upload', 'permission:add,certify_invoices'])
        ->name('uploadCertifyInvoiceBundleChunk');
    Route::post('/certifyInvoices/import-bundle/chunk/raw', [CertifyInvoiceController::class, 'uploadBundleRawChunk'])
        ->withoutMiddleware('throttle:api')
        ->middleware(['throttle:certify-import-upload', 'permission:add,certify_invoices']);
    Route::post('/certifyInvoices/import-bundle/start', [CertifyInvoiceController::class, 'startBundleImport'])->middleware('permission:add,certify_invoices')->name('startCertifyInvoiceBundleImport');
    Route::get('/certifyInvoices/import-bundle/status/{operationId}', [CertifyInvoiceController::class, 'bundleImportStatus'])->middleware('permission:add,certify_invoices')->name('getCertifyInvoiceBundleImportStatus');
    Route::post('/certifyInvoices/import-bundle', [CertifyInvoiceController::class, 'importBundle'])->middleware('permission:add,certify_invoices')->name('importCertifyInvoiceBundle');
    Route::post('/certifyInvoices/import-media-bundle', [CertifyInvoiceController::class, 'importMediaBundle'])->middleware('permission:add,certify_invoices')->name('importCertifyMediaBundle');
    Route::post('/certifyInvoices/import-products-csv', [CertifyInvoiceController::class, 'importProductsCsv'])->middleware('permission:add,certify_invoices')->name('importCertifyInvoiceProductsCsv');
    Route::post('/certifyInvoices/update/{id}', [CertifyInvoiceController::class, 'update'])->middleware('permission:edit,certify_invoices')->name('update');
    Route::delete('/certifyInvoices/delete/{id}', [CertifyInvoiceController::class, 'delete'])->middleware('permission:delete,certify_invoices')->name('deleteCertifyInvoice');
    Route::get('/certifyInvoices/getInvoiceData', [CertifyInvoiceController::class, 'getData'])->middleware('permission:list,certify_invoices')->name('getData');
    Route::get('/certifyInvoices/getLastID', [CertifyInvoiceController::class, 'getLastID'])->middleware('permission:list,certify_invoices')->name('getLastID');

    /** Certify Clients */
    Route::get('/certify-clients/list', [\App\Http\Controllers\CertifyClientController::class, 'getClients'])->middleware('permission:list,certify_invoices')->name('getCertifyClients');
    Route::get('/certify-clients/cities', [\App\Http\Controllers\CertifyClientController::class, 'getCities'])->middleware('permission:list,certify_invoices')->name('getCertifyClientCities');
    Route::post('/certify-clients/store', [\App\Http\Controllers\CertifyClientController::class, 'store'])->middleware('permission:add,certify_invoices')->name('storeCertifyClient');
    Route::post('/certify-clients/import-csv', [\App\Http\Controllers\CertifyClientController::class, 'importCsv'])->middleware('permission:add,certify_invoices')->name('importCertifyClientCsv');
    Route::post('/certify-clients/update/{id}', [\App\Http\Controllers\CertifyClientController::class, 'update'])->middleware('permission:edit,certify_invoices')->name('updateCertifyClient');
    Route::delete('/certify-clients/delete/{id}', [\App\Http\Controllers\CertifyClientController::class, 'delete'])->middleware('permission:delete,certify_invoices')->name('deleteCertifyClient');

    /** Certify Products */
    Route::get('/certify-products/list', [CertifyProductController::class, 'getProducts'])->middleware('permission:list,certify_invoices')->name('getCertifyProducts');
    Route::post('/certify-products/store', [CertifyProductController::class, 'store'])->middleware('permission:add,certify_invoices')->name('storeCertifyProduct');
    Route::post('/certify-products/import-csv', [CertifyProductController::class, 'importCsv'])->middleware('permission:add,certify_invoices')->name('importCertifyProductCsv');
    Route::post('/certify-products/update/{id}', [CertifyProductController::class, 'update'])->middleware('permission:edit,certify_invoices')->name('updateCertifyProduct');
    Route::delete('/certify-products/delete/{id}', [CertifyProductController::class, 'delete'])->middleware('permission:delete,certify_invoices')->name('deleteCertifyProduct');

    /** Cheques */
    Route::get('/cheques/list', [\App\Http\Controllers\ChequeController::class, 'getCheques'])->middleware('permission:list,payments')->name('getCheques');
    Route::get('/cheques/available', [\App\Http\Controllers\ChequeController::class, 'getAvailable'])->middleware('permission:list,payments')->name('getAvailableCheques');
    Route::get('/cheques/status/{chequeId}/{excludeCommandId}', [\App\Http\Controllers\ChequeController::class, 'getStatusExcluding'])->middleware('permission:list,payments')->name('getChequeStatusExcluding');
    Route::get('/cheques/status/{chequeId}', [\App\Http\Controllers\ChequeController::class, 'getStatus'])->middleware('permission:list,payments')->name('getChequeStatus');
    Route::post('/cheques/store', [\App\Http\Controllers\ChequeController::class, 'store'])->middleware('permission:add,payments')->name('storeCheque');
    Route::post('/cheques/import-csv', [\App\Http\Controllers\ChequeController::class, 'importCsv'])->middleware('permission:add,payments')->name('importChequeCsv');
    Route::post('/cheques/update/{id}', [\App\Http\Controllers\ChequeController::class, 'update'])->middleware('permission:edit,payments')->name('updateCheque');
    Route::post('/cheques/scan', [\App\Http\Controllers\ChequeController::class, 'scan'])->middleware('permission:add,payments')->name('scanCheque');
    Route::get('/cheques/preview-file', [\App\Http\Controllers\ChequeController::class, 'previewFile'])->middleware('permission:list,payments')->name('previewChequeFile');
    Route::get('/cheques/unify-status', [\App\Http\Controllers\ChequeController::class, 'unifyStatuses'])->middleware('permission:edit,payments')->name('unifyChequeStatuses');
    Route::delete('/cheques/delete/{id}', [\App\Http\Controllers\ChequeController::class, 'delete'])->middleware('permission:delete,payments')->name('deleteCheque');

    /** POS */
    Route::get('/pos/sales/list', [POSController::class, 'getSales'])->middleware('permission:list,sales')->name('getSales');
    Route::get('/pos/sales/badge-colors', [POSController::class, 'getSalesBadgeColors'])->middleware('permission:manage_badge_colors,sales');
    Route::post('/pos/sales/badge-colors/{user}', [POSController::class, 'updateSalesBadgeColor'])->middleware('permission:manage_badge_colors,sales');
    Route::get('/pos/sales/unpaid-reminder', [SalesUnpaidReminderController::class, 'show'])->middleware('permission:list,sales');
    Route::post('/pos/sales/unpaid-reminder', [SalesUnpaidReminderController::class, 'update'])->middleware('permission:list,sales');
    Route::get('/pos/sales/getPriceHistory/{clientId}/{productId}', [POSController::class, 'getPriceHistory'])->middleware('permission:list,sales')->name('getPriceHistory');
    Route::get('/pos/sales/getData', [POSController::class, 'getData'])->middleware('permission:list,sales')->name('getData');
    Route::post('/pos/sales/store', [POSController::class, 'store'])->middleware('permission:add,sales')->name('store');
    Route::get('/pos/sales/production-price/{department}', [\App\Http\Controllers\ProductionMonthlyPriceController::class, 'show']);
    Route::get('/pos/sales/production-price/{department}/history', [\App\Http\Controllers\ProductionMonthlyPriceController::class, 'history'])->middleware('permission:manage_production_prices,sales');
    Route::post('/pos/sales/production-price/{department}', [\App\Http\Controllers\ProductionMonthlyPriceController::class, 'save'])->middleware('permission:manage_production_prices,sales');
    Route::post('/pos/sales/import-csv', [POSController::class, 'importCsv'])->middleware('permission:add,sales')->name('importSalesCsv');
    Route::post('/pos/sales/import-items-csv', [POSController::class, 'importSaleItemsCsv'])->middleware('permission:add,sales')->name('importSaleItemsCsv');
    Route::post('/pos/sales/import-bundle', [POSController::class, 'importBundle'])->middleware('permission:add,sales')->name('importSalesBundle');
    Route::post('/pos/sales/delete', [POSController::class, 'deleteSale'])->middleware('permission:delete,sales')->name('deleteSale');
    Route::get('/pos/sale/getSale/{id}', [POSController::class, 'getSale'])->middleware('permission:list,sales')->name('getSale');
    Route::get('/pos/sale/getSaleData/{id}', [POSController::class, 'getSaleData'])->middleware('permission:list,sales')->name('getSale');
    Route::post('/pos/sales/update/{id}', [POSController::class, 'update'])->middleware('permission:edit,sales')->name('update');
    Route::post('/pos/sales/payment/create/{id}', [POSController::class, 'addPayment'])->middleware('permission:add,payments')->name('addPayment');
    Route::get('/pos/sales/payments/list', [POSController::class, 'listPayment'])->middleware('permission:list,payments')->name('listPayment');
    Route::post('/pos/payments/import-csv', [POSController::class, 'importPaymentsCsv'])->middleware('permission:add,payments')->name('importPaymentsCsv');
    Route::post('/pos/partial-payments/import-csv', [POSController::class, 'importPartialPaymentsCsv'])->middleware('permission:add,payments')->name('importPartialPaymentsCsv');
    Route::get('/pos/sales/payments/invoice/{sale_id}', [POSController::class, 'getSalePaymentsTotal'])->middleware('permission:list,payments');
    Route::post('/pos/sales/payment/create', [POSController::class, 'createPayment'])->middleware('permission:add,payments')->name('createPayment');
    Route::post('/pos/sales/payment/update', [POSController::class, 'updatePayment'])->middleware('permission:edit,payments')->name('updatePayment');
    Route::post('/pos/sales/payment/delete', [POSController::class, 'deletePayment'])->middleware('permission:delete,payments')->name('deletePayment');
    Route::post('/pos/stocks/recalculate', [POSController::class, 'recalculateStocks'])->middleware('permission:admin,dashboard')->name('recalculateStocks');
    Route::post('/pos/stocks/adjust', [POSController::class, 'adjustStock'])->middleware('permission:edit,products')->name('adjustStock');
    Route::get('/pos/benefits/list', [BenefitController::class, 'getBenefits'])->middleware('permission:list,benefits')->name('getBenefits');
    Route::post('/pos/benefits/store', [BenefitController::class, 'store'])->middleware('permission:add,benefits')->name('store');
    Route::get('/pos/benefits/analysis', [BenefitController::class, 'analysis'])->middleware('permission:list,benefits')->name('benefitAnalysis');
    Route::get('/pos/benefits/batch-selection', [BenefitController::class, 'getBatchSelectionData'])->middleware('permission:list,benefits')->name('getBenefitBatchSelectionData');
    Route::post('/pos/benefits/batch-selection', [BenefitController::class, 'syncBatchSelectionData'])->middleware('permission:edit,benefits')->name('syncBenefitBatchSelectionData');
    Route::get('/pos/benefits/{id}', [BenefitController::class, 'getArticlesBenefit'])->middleware('permission:list,benefits')->name('getArticlesBenefit');
    Route::delete('/pos/benefits/delete/{id}', [BenefitController::class, 'destroyBenefit'])->middleware('permission:delete,benefits')->name('destroyBenefit');
    Route::post('/pos/benefits/update/{id}', [BenefitController::class, 'updateBenefit'])->middleware('permission:edit,benefits')->name('updateBenefit');
    Route::post('/pos/benefits/charges/update/{id}', [BenefitController::class, 'updateBenefitCharges'])->middleware('permission:edit,benefits')->name('updateBenefitCharges');
    Route::get('/pos/benefits/refresh/{id}', [BenefitController::class, 'refreshBenefitData'])->middleware('permission:list,benefits')->name('refreshBenefitData');
    Route::get('/pos/benefits/fees', [BenefitController::class, 'getBenefitFees'])->middleware('permission:list,benefits')->name('getBenefitFees');
    Route::post('/pos/benefits/fees/{id}', [BenefitController::class, 'syncBenefitFees'])->middleware('permission:edit,benefits')->name('syncBenefitFees');
    Route::get('/pos/client/{id}/sales', [POSController::class, 'getClientInvoices'])->middleware('permission:list,sales')->name('getClientInvoices');
    Route::get('/pos/client/{id}/sales/{paymentId}/paid', [POSController::class, 'getPaidInvoices'])->middleware('permission:list,sales')->name('getClientInvoices');
    Route::post('/sales/{sale}/toggle-pickup', [POSController::class, 'updatePickUp'])->middleware('permission:edit,sales')->name('updatePickUp');
    Route::get('/pdf/sale/{id}', [PDFController::class, 'exportSaleDeliveryNote'])->middleware('permission:list,sales')->name('exportSaleDeliveryNote');
    Route::get('/pdf/sale-delivery/{id}', [PDFController::class, 'exportSaleDeliveryNote'])->middleware('permission:list,sales')->name('exportSaleDeliveryPdf');
    Route::get('/pdf/sale-preparation/{id}', [PDFController::class, 'exportSalePreparationNote'])->middleware('permission:list,sales')->name('exportSalePreparationNote');
    Route::get('/pdf/certify-invoice/{id}', [PDFController::class, 'exportCertifyInvoice'])->middleware('permission:list,certify_invoices')->name('exportCertifyInvoice');
    Route::get('/pdf/sub-certify-invoice/{id}', [PDFController::class, 'exportSubCertifyInvoice'])->middleware('permission:list,certify_invoices')->name('exportSubCertifyInvoice');
    Route::get('/pdf/multi-certify-invoices', [PDFController::class, 'exportMultiCertifyInvoices'])->middleware('permission:list,certify_invoices')->name('exportMultiCertifyInvoices');
    Route::get('/pdf/products/list', [PDFController::class, 'exportProductsList'])->middleware('permission:list,products')->name('exportProductsList');
    Route::get('/pdf/clients/list', [PDFController::class, 'exportClientsList'])->middleware('permission:list,clients')->name('exportClientsList');
    Route::get('/pdf/suppliers/list', [PDFController::class, 'exportSuppliersList'])->middleware('permission:list,suppliers')->name('exportSuppliersList');
    Route::get('/pdf/sales-suppliers/list', [PDFController::class, 'exportSalesSuppliersList'])->middleware('permission:list,suppliers')->name('exportSalesSuppliersList');
    Route::get('/pdf/employees/list', [PDFController::class, 'exportEmployeesList'])->middleware('permission:list,employees')->name('exportEmployeesList');
    Route::get('/pdf/employees/history/{id}', [PDFController::class, 'exportEmployeeHistory'])->middleware('permission:list,employees')->name('exportEmployeeHistory');
    Route::get('/pdf/employees/contract-template/{careerId}', [PDFController::class, 'exportEmployeeBlankContract'])->middleware('permission:list,employees')->name('exportEmployeeBlankContract');
    Route::get('/pdf/vacations/certificate/{careerId}', [PDFController::class, 'exportVacationCertificate'])->middleware('permission:list,vacations')->name('exportVacationCertificate');
    Route::get('/pdf/attendances/list', [PDFController::class, 'exportAttendancesList'])->middleware('permission:list,attendances')->name('exportAttendancesList');
    Route::get('/pdf/attendance-plans/monthly-work-days', [PDFController::class, 'exportMonthlyWorkDays'])->middleware('permission:list,attendances')->name('exportMonthlyWorkDays');
    Route::get('/pdf/attendance-plans/payroll-employees', [PDFController::class, 'exportPayrollEmployeesList'])->middleware('permission:list,attendances')->name('exportPayrollEmployeesList');
    Route::get('/pdf/attendance-plans/payroll', [PDFController::class, 'exportPayrollSheet'])->middleware('permission:list,attendances')->name('exportPayrollSheet');
    Route::get('/pdf/stock/report', [PDFController::class, 'exportStockReport'])->middleware('permission:list,sales')->name('exportStockReport');

    /** EMPLOYEES */
    Route::get('/employees/list', [EmployeeController::class, 'getEmployees'])->middleware('permission:list,employees')->name('getEmployees');
    Route::post('/employees/store', [EmployeeController::class, 'store'])->middleware('permission:add,employees')->name('store');
    Route::post('/employees/import-csv', [EmployeeController::class, 'importCsv'])->middleware('permission:add,employees')->name('importEmployeesCsv');
    Route::post('/employees/import-careers-csv', [EmployeeController::class, 'importCareersCsv'])->middleware('permission:add,employees')->name('importEmployeeCareersCsv');
    Route::post('/employees/update/{id}', [EmployeeController::class, 'update'])->middleware('permission:edit,employees')->name('update');
    Route::delete('/employees/delete/{id}', [EmployeeController::class, 'destroy'])->middleware('permission:delete,employees')->name('destroy');
    Route::get('/employees/{id}', [EmployeeController::class, 'getEmployee'])->middleware('permission:list,employees')->name('getEmployee');
    Route::get('/cities/list', [EmployeeController::class, 'getCities'])->middleware('permission:list,employees')->name('getCities');

    /** Attendances */
    Route::get('/attendances/list', [AttendanceController::class, 'getAttendances'])->middleware('permission:list,attendances')->name('getAttendances');
    Route::get('/attendances/getAttendanceData/{id}', [AttendanceController::class, 'getAttendanceData'])->middleware('permission:view,attendances')->name('getAttendanceData');
    Route::post('/attendances/store', [AttendanceController::class, 'store'])->middleware('permission:add,attendances')->name('store');
    Route::post('/attendances/submit', [AttendanceController::class, 'submit'])->middleware('permission:add,attendances')->name('submit');
    Route::get('/attendances/overview', [AttendanceController::class, 'getPlanningOverview'])->middleware('permission:view,attendances')->name('getAttendancePlanningOverview');
    Route::get('/attendances/{id}', [AttendanceController::class, 'getAttendance'])->whereNumber('id')->middleware('permission:view,attendances')->name('getAttendance');
    Route::get('/attendances/getAttendanceByID/{id}', [AttendanceController::class, 'getAttendanceByID'])->middleware('permission:view,attendances')->name('getAttendanceByID');
    Route::get('/attendances/edit/{id}', [AttendanceController::class, 'getAttendance'])->middleware('permission:edit,attendances')->name('getAttendance');
    Route::post('/attendances/update', [AttendanceController::class, 'update'])->middleware('permission:edit,attendances')->name('update');
    Route::post('/attendances/AddEmployeeToAttendance', [AttendanceController::class, 'AddEmployeeToAttendance'])->middleware('permission:edit,attendances')->name('AddEmployeeToAttendance');
    Route::post('/attendances/RemoveEmployeeFromAttendance', [AttendanceController::class, 'RemoveEmployeeFromAttendance'])->middleware('permission:edit,attendances')->name('RemoveEmployeeFromAttendance');
    Route::get('attendances/employees/list/{id}', [AttendanceController::class, 'fetchEmployeesByAttendance'])->middleware('permission:list,attendances')->name('fetchEmployeesByAttendance');
    Route::get('attendances/contracts/list', [AttendanceController::class, 'getContractsHistory'])->middleware('permission:list,attendances')->name('getContractsHistory');
    Route::post('attendances/updateEndDate/{id}', [AttendanceController::class, 'updateEndDate'])->middleware('permission:edit,attendances')->name('updateEndDate');
    Route::post('attendances/addNewEmployeeAttendanceRecord/{id}', [AttendanceController::class, 'NewEmployeeAttendanceRecord'])->middleware('permission:edit,attendances')->name('NewEmployeeAttendanceRecord');
    Route::get('/attendances/career/delete/{id}', [AttendanceController::class, 'deleteEmployeeCareer'])->middleware('permission:delete,attendances')->name('deleteEmployeeCareer');

    /** Attendance planning */
    Route::get('/attendance-plans/shifts', [\App\Http\Controllers\ShiftPlanningController::class, 'index'])->middleware('permission:list,attendances');
    Route::post('/attendance-plans/shifts', [\App\Http\Controllers\ShiftPlanningController::class, 'store'])->middleware('permission:edit,attendances');
    Route::delete('/attendance-plans/shifts/{plan}', [\App\Http\Controllers\ShiftPlanningController::class, 'destroy'])->whereNumber('plan')->middleware('permission:delete,attendances');
    Route::delete('/attendance-plans/shifts/{plan}/versions/{version}', [\App\Http\Controllers\ShiftPlanningController::class, 'destroyVersion'])->whereNumber('plan')->whereNumber('version')->middleware('permission:delete,attendances');
    Route::get('/attendance-plans/active-employees', [\App\Http\Controllers\AttendancePlanningController::class, 'getActiveEmployees'])->middleware('permission:list,attendances')->name('getAttendanceActiveEmployees');
    Route::post('/attendance-plans/active-employees', [\App\Http\Controllers\AttendancePlanningController::class, 'saveActiveEmployees'])->middleware('permission:edit,attendances')->name('saveAttendanceActiveEmployees');
    Route::get('/attendance-plans/monthly-work-days', [\App\Http\Controllers\AttendancePlanningController::class, 'getMonthlyWorkDays'])->middleware('permission:list,attendances')->name('getAttendanceMonthlyWorkDays');
    Route::get('/attendance-plans/suggested-work-days', [\App\Http\Controllers\AttendancePlanningController::class, 'getSuggestedWorkDays'])->middleware('permission:list,attendances');
    Route::post('/attendance-plans/monthly-work-days', [\App\Http\Controllers\AttendancePlanningController::class, 'saveMonthlyWorkDays'])->middleware('permission:edit,attendances')->name('saveAttendanceMonthlyWorkDays');
    Route::get('/attendance-plans/payroll', [\App\Http\Controllers\AttendancePlanningController::class, 'getPayrollSheet'])->middleware('permission:list,attendances')->name('getAttendancePayrollSheet');
    Route::post('/attendance-plans/payroll', [\App\Http\Controllers\AttendancePlanningController::class, 'savePayrollSheet'])->middleware('permission:edit,attendances')->name('saveAttendancePayrollSheet');

    /** LOGS */
    Route::post('/clients/log', [ClientLogController::class, 'getLog'])->name('getLog');
    Route::post('/clients/log/generate', [ClientLogController::class, 'getALLLog'])->name('getLog');

    /** DEPARTMENTS */
    Route::group(['prefix' => 'departments'], function () {
        Route::get('/index', [DepartmentController::class, 'index'])->middleware('permission:list,departments');
        Route::get('/list', [DepartmentController::class, 'list'])->middleware('permission:list,departments');
        Route::post('/create', [DepartmentController::class, 'create'])->middleware('permission:add,departments');
        Route::post('/update', [DepartmentController::class, 'update'])->middleware('permission:edit,departments');
        Route::post('/delete', [DepartmentController::class, 'delete'])->middleware('permission:delete,departments');
    });
});

/**
 *  supplier
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::group(['prefix' => 'suppliers'], function () {
        Route::post('/list', [SupplierController::class, 'getSuppliers'])->middleware('permission:list,suppliers');
        Route::post('/create', [SupplierController::class, 'create'])->middleware('permission:add,suppliers');
        Route::post('/update', [SupplierController::class, 'update'])->middleware('permission:edit,suppliers');
        Route::post('/delete', [SupplierController::class, 'delete'])->middleware('permission:delete,suppliers');
    });

    Route::group(['prefix' => 'sales-suppliers'], function () {
        Route::get('/list', [SalesSupplierController::class, 'getSuppliers'])->middleware('permission:list,suppliers');
        Route::get('/getData', [SalesSupplierController::class, 'getData'])->middleware('permission:list,suppliers');
        Route::post('/create', [SalesSupplierController::class, 'create'])->middleware('permission:add,suppliers');
        Route::post('/update/{id}', [SalesSupplierController::class, 'update'])->middleware('permission:edit,suppliers');
        Route::post('/delete', [SalesSupplierController::class, 'delete'])->middleware('permission:delete,suppliers');
    });

    Route::group(['prefix' => 'supplies'], function () {
        Route::get('/list', [SupplyController::class, 'getSupplies'])->middleware('permission:list,suppliers');
        Route::get('/getData', [SupplyController::class, 'getData'])->middleware('permission:list,suppliers');
        Route::get('/stock-batches', [SupplyController::class, 'getStockBatches'])->middleware('permission:list,suppliers');
        Route::post('/store', [SupplyController::class, 'store'])->middleware('permission:add,suppliers');
        Route::post('/update/{id}', [SupplyController::class, 'update'])->middleware('permission:edit,suppliers');
        Route::get('/show/{id}', [SupplyController::class, 'show'])->middleware('permission:list,suppliers');
        Route::post('/delete', [SupplyController::class, 'delete'])->middleware('permission:delete,suppliers');
    });

    Route::group(['prefix' => 'import-proformas'], function () {
        Route::get('/list', [ImportProformaController::class, 'index'])->middleware('permission:list,suppliers');
        Route::post('/store', [ImportProformaController::class, 'store'])->middleware('permission:add,suppliers');
        Route::get('/show/{id}', [ImportProformaController::class, 'show'])->middleware('permission:list,suppliers');
        Route::post('/update/{id}', [ImportProformaController::class, 'update'])->middleware('permission:edit,suppliers');
        Route::delete('/delete/{id}', [ImportProformaController::class, 'destroy'])->middleware('permission:delete,suppliers');
    });

    Route::group(['prefix' => 'importation-invoices'], function () {
        Route::get('/list', [ImportationInvoiceController::class, 'list'])->middleware('permission:list,importations');
        Route::post('/store', [ImportationInvoiceController::class, 'store'])->middleware('permission:add,importations');
        Route::post('/update/{id}', [ImportationInvoiceController::class, 'update'])->middleware('permission:edit,importations');
        Route::delete('/delete/{id}', [ImportationInvoiceController::class, 'delete'])->middleware('permission:delete,importations');
    });

    Route::group(['prefix' => 'importations'], function () {
        Route::get('/', [ImportOperationController::class, 'index'])->middleware('permission:list,importations');
        Route::post('/', [ImportOperationController::class, 'store'])->middleware('permission:add,importations');
        Route::get('/{id}/overview', [ImportOperationController::class, 'overview'])->middleware('permission:list,importations');
        Route::post('/{id}/parent-invoices', [ImportOperationController::class, 'storeParent'])->middleware('permission:add,importations');
        Route::post('/{id}/parent-invoices/{parentId}', [ImportOperationController::class, 'updateParent'])->middleware('permission:edit,importations');
        Route::delete('/{id}/parent-invoices/{parentId}', [ImportOperationController::class, 'destroyParent'])->middleware('permission:delete,importations');
        Route::post('/parent-invoices/{parentId}/domicile', [ImportOperationController::class, 'markDomiciled'])->middleware('permission:edit,importations');
        Route::post('/parent-invoices/{parentId}/close', [ImportOperationController::class, 'closeOperation'])->middleware('permission:edit,importations');
        Route::get('/{id}/parent-invoices/{parentId}/balances', [ImportOperationController::class, 'balances'])->middleware('permission:list,importations');
        Route::post('/{id}/parent-invoices/{parentId}/partials', [ImportOperationController::class, 'storePartial'])->middleware('permission:add,importations');
        Route::post('/{id}/parent-invoices/{parentId}/partials/{partialId}', [ImportOperationController::class, 'updatePartial'])->middleware('permission:edit,importations');
        Route::put('/partials/{id}/real', [ImportOperationController::class, 'saveRealValues'])->middleware('permission:edit,importations');
        Route::delete('/{id}/parent-invoices/{parentId}/partials/{partialId}', [ImportOperationController::class, 'destroyPartial'])->middleware('permission:delete,importations');
        Route::post('/{id}/factory-orders', [ImportOperationController::class, 'storeFactoryOrder'])->middleware('permission:add,importations');
        Route::post('/{id}/factory-orders/{orderId}', [ImportOperationController::class, 'updateFactoryOrder'])->middleware('permission:edit,importations');
        Route::delete('/{id}/factory-orders/{orderId}', [ImportOperationController::class, 'destroyFactoryOrder'])->middleware('permission:delete,importations');
        Route::post('/{id}/containers', [ImportOperationController::class, 'storeContainer'])->middleware('permission:add,importations');
        Route::post('/{id}/containers/{containerId}', [ImportOperationController::class, 'updateContainer'])->middleware('permission:edit,importations');
        Route::delete('/{id}/containers/{containerId}', [ImportOperationController::class, 'destroyContainer'])->middleware('permission:delete,importations');
        Route::post('/{id}/costs', [ImportOperationController::class, 'storeCost'])->middleware('permission:add,importations');
        Route::post('/{id}/costs/{costId}', [ImportOperationController::class, 'updateCost'])->middleware('permission:edit,importations');
        Route::delete('/{id}/costs/{costId}', [ImportOperationController::class, 'destroyCost'])->middleware('permission:delete,importations');
        Route::post('/{id}/payments', [ImportOperationController::class, 'storePayment'])->middleware('permission:add,importations');
        Route::post('/{id}/commissions', [ImportOperationController::class, 'storeCommission'])->middleware('permission:add,importations');
        Route::post('/{id}/documents', [ImportOperationController::class, 'storeDocument'])->middleware('permission:add,importations');
        Route::get('/{id}/reconciliation', [ImportOperationController::class, 'reconciliation'])->middleware('permission:list,importations');
    });

    Route::group(['prefix' => 'importation-payments'], function () {
        Route::get('/list/{invoice_id?}', [ImportationPaymentController::class, 'list'])->middleware('permission:list,importations');
        Route::post('/store', [ImportationPaymentController::class, 'store'])->middleware('permission:add,importations');
        Route::post('/update/{id}', [ImportationPaymentController::class, 'update'])->middleware('permission:edit,importations');
        Route::delete('/delete/{id}', [ImportationPaymentController::class, 'delete'])->middleware('permission:delete,importations');
    });

    Route::group(['prefix' => 'importation-money-balance'], function () {
        Route::get('/list', [ImportationMoneyBalanceController::class, 'list'])->middleware('permission:list,importations');
        Route::post('/store', [ImportationMoneyBalanceController::class, 'store'])->middleware('permission:add,importations');
        Route::post('/update/{id}', [ImportationMoneyBalanceController::class, 'update'])->middleware('permission:edit,importations');
        Route::delete('/delete/{id}', [ImportationMoneyBalanceController::class, 'delete'])->middleware('permission:delete,importations');
    });

    Route::group(['prefix' => 'money-receipt-papers'], function () {
        Route::get('/list', [MoneyReceiptPaperController::class, 'list'])->middleware('permission:list,importations');
        Route::post('/store', [MoneyReceiptPaperController::class, 'store'])->middleware('permission:add,importations');
        Route::post('/update/{id}', [MoneyReceiptPaperController::class, 'update'])->middleware('permission:edit,importations');
        Route::delete('/delete/{id}', [MoneyReceiptPaperController::class, 'delete'])->middleware('permission:delete,importations');
    });

    Route::group(['prefix' => 'entrepreneur-settlements'], function () {
        Route::get('/entrepreneurs/list', [EntrepreneurSettlementController::class, 'listEntrepreneurs'])->middleware('permission:list,importations');
        Route::post('/entrepreneurs/store', [EntrepreneurSettlementController::class, 'storeEntrepreneur'])->middleware('permission:add,importations');
        Route::delete('/entrepreneurs/delete/{id}', [EntrepreneurSettlementController::class, 'deleteEntrepreneur'])->middleware('permission:delete,importations');
        Route::get('/list', [EntrepreneurSettlementController::class, 'list'])->middleware('permission:list,importations');
        Route::post('/store', [EntrepreneurSettlementController::class, 'store'])->middleware('permission:add,importations');
        Route::post('/update/{id}', [EntrepreneurSettlementController::class, 'update'])->middleware('permission:edit,importations');
        Route::delete('/delete/{id}', [EntrepreneurSettlementController::class, 'delete'])->middleware('permission:delete,importations');
        Route::post('/{settlement_id}/transactions/store', [EntrepreneurSettlementController::class, 'storeTransaction'])->middleware('permission:add,importations');
        Route::post('/transactions/update/{id}', [EntrepreneurSettlementController::class, 'updateTransaction'])->middleware('permission:edit,importations');
        Route::delete('/transactions/delete/{id}', [EntrepreneurSettlementController::class, 'deleteTransaction'])->middleware('permission:delete,importations');
    });

    Route::group(['prefix' => 'sub-certify-invoices'], function () {
        Route::get('/list', [SubCertifyInvoiceController::class, 'getInvoices'])->middleware('permission:list,certify_invoices');
        Route::get('/getInvoice/{id}', [SubCertifyInvoiceController::class, 'getInvoice'])->middleware('permission:list,certify_invoices');
        Route::post('/store', [SubCertifyInvoiceController::class, 'store'])->middleware('permission:add,certify_invoices');
        Route::post('/update/{id}', [SubCertifyInvoiceController::class, 'update'])->middleware('permission:edit,certify_invoices');
        Route::delete('/delete/{id}', [SubCertifyInvoiceController::class, 'delete'])->middleware('permission:delete,certify_invoices');
        Route::post('/import-csv', [SubCertifyInvoiceController::class, 'importCsv'])->middleware('permission:add,certify_invoices');
        Route::post('/import-products-csv', [SubCertifyInvoiceController::class, 'importProductsCsv'])->middleware('permission:add,certify_invoices');
        Route::get('/getInvoiceData', [SubCertifyInvoiceController::class, 'getInvoiceData'])->middleware('permission:list,certify_invoices');
        Route::get('/getLastID', [SubCertifyInvoiceController::class, 'getLastID'])->middleware('permission:list,certify_invoices');
    });

    Route::group(['prefix' => 'returns'], function () {
        Route::get('/list', [ProductReturnController::class, 'getReturns'])->middleware('permission:list,returns');
        Route::post('/store', [ProductReturnController::class, 'store'])->middleware('permission:add,returns');
        Route::post('/import-csv', [ProductReturnController::class, 'importReturnsCsv'])->middleware('permission:add,returns');
        Route::post('/import-lists-csv', [ProductReturnController::class, 'importReturnListsCsv'])->middleware('permission:add,returns');
        Route::get('/getData', [ProductReturnController::class, 'getData'])->middleware('permission:list,returns');
        Route::post('/delete', [ProductReturnController::class, 'deleteReturn'])->middleware('permission:delete,returns');
        Route::post('/update/{id}', [ProductReturnController::class, 'update'])->middleware('permission:edit,returns');
        Route::get('/getReturnData/{id}', [ProductReturnController::class, 'getReturnData'])->middleware('permission:list,returns');
        Route::get('/getReturn/{id}', [ProductReturnController::class, 'getReturn'])->middleware('permission:list,returns');
    });

    Route::group(['prefix' => '/employees/vacation'], function () {
        Route::post('/store/{id}', [VacationController::class, 'store'])->middleware('permission:add,vacations');
        Route::post('/import-csv', [VacationController::class, 'importCsv'])->middleware('permission:add,vacations');
        Route::post('/update/{id}', [VacationController::class, 'update'])->middleware('permission:edit,vacations');
        Route::get('/list/{id}', [VacationController::class, 'getVacationsByEmployee'])->middleware('permission:list,vacations');
        Route::get('/list-by-career/{id}', [VacationController::class, 'getVacationsByCareer'])->middleware('permission:list,vacations');
        Route::get('/list', [VacationController::class, 'getVacations'])->middleware('permission:list,vacations');
        Route::get('/summary/{id}', [VacationController::class, 'getEmployeeVacationSummary'])->middleware('permission:view,vacations');
        Route::delete('/delete/{id}', [VacationController::class, 'destroy'])->middleware('permission:delete,vacations');
        Route::get('/{id}', [VacationController::class, 'getVacation'])->middleware('permission:view,vacations');
    });

    Route::group(['prefix' => '/dashboard'], function () {
        Route::get('/vacations', [DashboardController::class, 'getEmployeeInVacation'])->middleware('permission:admin,dashboard');
        Route::get('/incoming-vacations', [DashboardController::class, 'getIncomingVacations'])->middleware('permission:admin,dashboard')->name('incoming-vacations');
        Route::get('/maintenances/incoming', [DashboardController::class, 'getIncoming'])->middleware('permission:admin,dashboard');
        Route::get('/maintenances/recent', [DashboardController::class, 'getRecent'])->middleware('permission:admin,dashboard');
        Route::get('/maintenances', [DashboardController::class, 'getMaintenance'])->middleware('permission:admin,dashboard');
        Route::get('/admin', [DashboardController::class, 'getAdminDashboard'])->middleware('permission:admin,dashboard');
    });

    Route::group(['prefix' => '/roles'], function () {
        Route::get('/list', [RoleController::class, 'list'])->middleware('permission:list,roles');
        Route::post('/store', [RoleController::class, 'store'])->middleware('permission:add,roles');
        Route::post('/update/{id}', [RoleController::class, 'update'])->middleware('permission:edit,roles');
        Route::delete('/delete/{id}', [RoleController::class, 'delete'])->middleware('permission:delete,roles');
    });

    Route::group(['prefix' => '/permissions'], function () {
        Route::get('/list', [PermissionController::class, 'list'])->middleware('permission:list,permissions');
        Route::post('/store', [PermissionController::class, 'store'])->middleware('permission:add,permissions');
        Route::post('/update/{id}', [PermissionController::class, 'update'])->middleware('permission:edit,permissions');
        Route::delete('/delete/{id}', [PermissionController::class, 'delete'])->middleware('permission:delete,permissions');
    });

    Route::group(['prefix' => '/assets'], function () {
        Route::get('/list', [AssetController::class, 'list'])->middleware('permission:list,assets');
        Route::get('/{id}/components', [AssetController::class, 'getComponents'])->middleware('permission:list,assets');
        Route::post('/store', [AssetController::class, 'store'])->middleware('permission:add,assets');
        Route::post('/update/{id}', [AssetController::class, 'update'])->middleware('permission:edit,assets');
        Route::delete('/delete/{id}', [AssetController::class, 'delete'])->middleware('permission:delete,assets');
    });

    Route::group(['prefix' => '/components'], function () {
        Route::get('/list', [ComponentController::class, 'list'])->middleware('permission:list,components');
        Route::post('/store', [ComponentController::class, 'store'])->middleware('permission:add,components');
        Route::post('/update/{id}', [ComponentController::class, 'update'])->middleware('permission:edit,components');
        Route::delete('/delete/{id}', [ComponentController::class, 'delete'])->middleware('permission:delete,components');
    });

    Route::group(['prefix' => '/reports'], function () {
        Route::get('/statistics', [\App\Http\Controllers\ReportController::class, 'statistics'])->middleware('permission:list,reports');
        Route::get('/monthly-payable', [\App\Http\Controllers\ReportController::class, 'monthlyPayable'])->middleware('permission:list,reports');
    });
});
Route::group(['prefix' => '/maintenances'], function () {
    Route::get('/list', [MaintenanceController::class, 'list'])->middleware('permission:list,maintenance');
    Route::post('/store', [MaintenanceController::class, 'store'])->middleware('permission:add,maintenance');
    Route::post('/update/{id}', [MaintenanceController::class, 'update'])->middleware('permission:edit,maintenance');
    Route::delete('/delete/{id}', [MaintenanceController::class, 'delete'])->middleware('permission:delete,maintenance');

    Route::get('/recent', [MaintenanceController::class, 'recent'])->middleware('permission:list,maintenance');

})->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::group(['prefix' => 'zk-mobile'], function () {
    Route::post('/login', [\App\Http\Controllers\ZKMobileApiController::class, 'login']);

    Route::get('/employees', [\App\Http\Controllers\ZKMobileApiController::class, 'getEmployees']);
    Route::get('/attendance', [\App\Http\Controllers\ZKMobileApiController::class, 'getAttendance']);

});

Route::group(['prefix' => 'zk-assignments'], function () {
    Route::get('/zk-employees', [ZKAssignmentController::class, 'getZKEmployees']);
    Route::get('/unlinked-employees', [ZKAssignmentController::class, 'getUnlinkedEmployees']);
    Route::get('/available-zk', [ZKAssignmentController::class, 'getAvailableZKEmployees']);
    Route::post('/link', [ZKAssignmentController::class, 'linkEmployee']);
    Route::post('/release', [ZKAssignmentController::class, 'releaseAssignment']);
    Route::get('/history/{employee_id}', [ZKAssignmentController::class, 'getEmployeeHistory']);
    Route::get('/attendance-history/{employee_id}', [ZKAssignmentController::class, 'getAttendanceHistory']);
    Route::get('/attendance-by-date/{date}', [ZKAssignmentController::class, 'getAttendanceByDate']);
    Route::get('/zk-history/{zk_employee_id}', [ZKAssignmentController::class, 'getZKHistory']);
});

/** COMPANIES */
Route::group(['prefix' => 'companies'], function () {
    Route::get('/list', [CompanyController::class, 'index'])->middleware('permission:list,companies');
    Route::post('/store', [CompanyController::class, 'store'])->middleware('permission:add,companies');
    Route::get('/show/{company}', [CompanyController::class, 'show'])->middleware('permission:list,companies');
    Route::post('/update/{company}', [CompanyController::class, 'update'])->middleware('permission:edit,companies');
    Route::delete('/delete/{company}', [CompanyController::class, 'destroy'])->middleware('permission:delete,companies');
})->middleware('auth:sanctum');

/** BUSINESSES */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/businesses/current', [BusinessController::class, 'current']);
    Route::post('/businesses/store', [BusinessController::class, 'store'])->middleware('permission:add,companies');
});

/** REAL LOGISTICS INVOICES */
Route::group(['prefix' => 'real-logistics-invoices'], function () {
    Route::get('/list', [RealLogisticsInvoiceController::class, 'index'])->middleware('permission:list,logistics');
    Route::post('/store', [RealLogisticsInvoiceController::class, 'store'])->middleware('permission:add,logistics');
    Route::get('/show/{realLogisticsInvoice}', [RealLogisticsInvoiceController::class, 'show'])->middleware('permission:list,logistics');
    Route::post('/update/{realLogisticsInvoice}', [RealLogisticsInvoiceController::class, 'update'])->middleware('permission:edit,logistics');
    Route::delete('/delete/{realLogisticsInvoice}', [RealLogisticsInvoiceController::class, 'destroy'])->middleware('permission:delete,logistics');
    Route::match(['get', 'post'], '/preview/{id?}', [RealLogisticsInvoiceController::class, 'previewPdf'])->middleware('permission:preview,logistics');
    Route::match(['get', 'post'], '/preview-pdf/{id?}', [RealLogisticsInvoiceController::class, 'previewPdf'])->middleware('permission:preview,logistics');
    Route::get('/export-pdf/{id}', [RealLogisticsInvoiceController::class, 'exportPdf'])->middleware('permission:download,logistics');
})->middleware('auth:sanctum');

/** CASHBOOK MODULE */
Route::group(['middleware' => 'auth:sanctum'], function () {
    // Cashbooks
    Route::group(['prefix' => 'cashbooks'], function () {
        Route::get('', [CashbookController::class, 'index'])->middleware('permission:list,cashbooks');
        Route::post('/', [CashbookController::class, 'store'])->middleware('permission:add,cashbooks');
        Route::get('/{id}', [CashbookController::class, 'show'])->middleware('permission:view,cashbooks');
        Route::put('/{id}', [CashbookController::class, 'update'])->middleware('permission:edit,cashbooks');
        Route::delete('/{id}', [CashbookController::class, 'destroy'])->middleware('permission:delete,cashbooks');
        Route::get('/{id}/summary', [CashbookController::class, 'summary'])->middleware('permission:view,cashbooks');
        Route::get('/{id}/export-pdf', [CashbookController::class, 'exportPdf'])->middleware('permission:export,cashbook_entries');
        Route::post('/{id}/import-excel', [CashbookController::class, 'importExcel'])->middleware('permission:sync,cashbooks');

        Route::get('/{id}/lookups', [CashbookLookupController::class, 'index'])->middleware('permission:list,cashbook_settings');
        Route::get('/{id}/lookups/{type}', [CashbookLookupController::class, 'list'])->middleware('permission:list,cashbook_settings');
        Route::post('/{id}/lookups/{type}', [CashbookLookupController::class, 'store'])->middleware('permission:add,cashbook_settings');
        Route::match(['put', 'post'], '/{id}/lookups/{type}/{lookupId}', [CashbookLookupController::class, 'update'])->middleware('permission:edit,cashbook_settings');
        Route::delete('/{id}/lookups/{type}/{lookupId}', [CashbookLookupController::class, 'destroy'])->middleware('permission:delete,cashbook_settings');

        Route::get('/{id}/members', [CashbookMemberController::class, 'index'])->middleware('permission:list,cashbook_settings');
        Route::post('/{id}/members', [CashbookMemberController::class, 'store'])->middleware('permission:add,cashbook_settings');
        Route::put('/{id}/members/{memberId}', [CashbookMemberController::class, 'update'])->middleware('permission:edit,cashbook_settings');
        Route::delete('/{id}/members/{memberId}', [CashbookMemberController::class, 'destroy'])->middleware('permission:delete,cashbook_settings');

        // Transactions within a cashbook
        Route::get('/{id}/transactions', [TransactionController::class, 'index'])->middleware('permission:list,transactions');
        Route::post('/{id}/transactions', [TransactionController::class, 'store']);
    });

    // Standalone Transactions
    Route::group(['prefix' => 'transactions'], function () {
        Route::get('/{id}', [TransactionController::class, 'show'])->middleware('permission:list,transactions');
        Route::match(['put', 'post'], '/{id}', [TransactionController::class, 'update'])->middleware('permission:edit,cashbook_entries');
        Route::delete('/{id}', [TransactionController::class, 'destroy'])->middleware('permission:delete,cashbook_entries');
    });
});
