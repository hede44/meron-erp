<?php

use App\Domain\Debts\StatementService;
use App\Domain\Finance\CashRegisterService;
use App\Domain\Reporting\ReportExportService;
use App\Domain\Settings\SettingService;
use App\Http\Controllers\LocaleSwitchController;
use App\Http\Middleware\SetUserLocale;
use App\Livewire\Display\CustomerDisplayComponent;
use App\Livewire\Pos\PosTerminalComponent;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', SetUserLocale::class])->group(function (): void {
    Route::get('/', function () {
        $user = auth()->user();
        if ($user && ! $user->can('view_dashboard') && $user->can('access_retail_pos')) {
            return redirect()->route('erp.pos');
        }

        return redirect('/admin');
    });
    Route::get('/locale/{locale}', LocaleSwitchController::class)->name('erp.locale.switch');

    // Public per-terminal Customer-Facing Display (strictly sanitized DTO, zero admin/cost/debt leakage)
    Route::get('/customer-display/{terminal:uuid}', CustomerDisplayComponent::class)
        ->name('erp.customer-display');

    // Authenticated Cashier POS, Receipt Printing & A4 Account Statements
    Route::middleware(['auth'])->group(function (): void {
        Route::get('/pos', PosTerminalComponent::class)->name('erp.pos');

        Route::get('/receipt/{sale}', function (Sale $sale) {
            abort_unless(auth()->user()?->can('access_retail_pos') || auth()->user()?->can('view_sales'), 403);

            return view('print.retail-receipt', ['sale' => $sale->load('items', 'creator')]);
        })->name('erp.receipt.print');

        Route::get('/wholesale-invoice/{sale}', function (Sale $sale) {
            abort_unless(auth()->user()?->can('view_sales'), 403);

            return view('print.wholesale-invoice', ['sale' => $sale->load('items', 'customer', 'creator')]);
        })->name('erp.wholesale.print');

        Route::get('/purchase-receipt/{purchase}', function (Purchase $purchase, SettingService $settings) {
            abort_unless(auth()->user()?->can('view_purchases'), 403);

            return view('print.purchase-receipt', [
                'purchase' => $purchase->load('items', 'supplier', 'meatStockPool', 'creator'),
                'business' => $settings->group('business'),
            ]);
        })->name('erp.purchase.receipt');

        Route::get('/shift-receipt/{session}', function (CashRegisterSession $session, CashRegisterService $registerService, SettingService $settings) {
            abort_unless(auth()->user()?->can('open_close_cash_register') || auth()->user()?->can('manage_cash_registers'), 403);

            return view('print.shift-closing-receipt', [
                'summary' => $registerService->shiftSummary($session),
                'business' => $settings->group('business'),
            ]);
        })->name('erp.shift.receipt');

        Route::get('/statement/{customer}/{type}', function (Request $request, Customer $customer, string $type, StatementService $statements, SettingService $settings) {
            abort_unless(auth()->user()?->can('view_account_statements'), 403);

            $from = $request->query('from');
            $to = $request->query('to');

            $statement = match ($type) {
                'summary' => $statements->summaryStatement($customer, $from, $to),
                'detailed' => $statements->detailedStatement($customer, $from, $to),
                'outstanding' => $statements->outstandingDebtStatement($customer),
                default => abort(404),
            };

            return view('print.customer-statement', [
                'type' => $type,
                'statement' => $statement,
                'business' => $settings->group('business'),
            ]);
        })->name('erp.statement.print');

        Route::get('/products-plu-list', function (SettingService $settings) {
            abort_unless(
                auth()->user()?->can('view_products')
                || auth()->user()?->can('manage_products'),
                403
            );

            $products = Product::query()
                ->with(['category', 'meatStockPool', 'baseUnit', 'defaultSellingUnit', 'unitConversions', 'barcodes'])
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            return view('print.products-plu-list', [
                'products' => $products,
                'business' => $settings->group('business'),
            ]);
        })->name('erp.products.plu-list');

        Route::get('/reports/export/{report}/{format}', function (Request $request, string $report, string $format, ReportExportService $exporter) {
            abort_unless(auth()->user()?->can('export_reports'), 403);

            $from = $request->query('from');
            $to = $request->query('to');

            if ($format === 'pdf') {
                $pdfBinary = $exporter->generatePdf($report, $from, $to);

                return response($pdfBinary, 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => "attachment; filename=\"{$report}.pdf\"",
                ]);
            }

            if ($format === 'xlsx') {
                $path = $exporter->generateXlsx($report, $from, $to);

                return response()->download($path, "{$report}.xlsx")->deleteFileAfterSend(true);
            }

            abort(404);
        })->name('erp.reports.export');
    });
});
