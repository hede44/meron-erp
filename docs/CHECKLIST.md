# Meat Market ERP & POS — Development Checklist

Status legend: `[ ]` Pending | `[/]` In Progress | `[x]` Completed & Tested

---

## Pre-Coding Architecture & Setup
- [x] Inspect existing workspace & preserve existing files (isolated app in `erp/`)
- [x] Create detailed 9-phase implementation plan (`erp/docs/01-implementation-plan.md`)
- [x] Design normalized database schema & ERD (`erp/docs/02-database-schema.md`)
- [x] Document financial, accounting & inventory transaction rules (`erp/docs/03-transaction-and-accounting-rules.md`)
- [x] Document architecture decisions (`erp/docs/04-architecture-decisions.md`)
- [x] Local dev prerequisites ready (PHP 8.6, Composer 2.11, Node.js 26, npm 11, MariaDB 13.1, Xcode CLI license)

---

## Phase 1: Foundation
- [x] Scaffold Laravel 13 + Filament 5 in `erp/` & verify package compatibility
- [x] Configure `Asia/Baghdad`, `IQD` money helper, `ckb` (RTL) / `en` / `ar` localization, Kurdish fonts, numeral switcher, language switcher
- [x] Configure Admin Panel with 8 Kurdish/English/Arabic navigation groups, light/dark mode, semantic colors, configurable branding
- [x] Install & configure Spatie Permission (8 roles + granular permissions) & Policies
- [x] Install & configure Spatie Activitylog, Laravel Reverb, Spatie Backup
- [x] Core migrations & seeders (`branches`, `users`, `settings`, `pos_terminals`, `invoice_sequences`, `chart_of_accounts`, `financial_accounts`)
- [x] Phase 1 automated tests passing (6/6 tests, 40 assertions)

## Phase 2: Products & Purchasing
- [x] Migrations, models, enums & seeders: `categories`, `units`, `products`, `product_barcodes`, `product_unit_conversions`, `suppliers`, `purchases`, `purchase_items`, `purchase_returns`, `purchase_return_items`, `supplier_ledger_entries`
- [x] Product management Filament Resource (3-language names, 8 product types, multiple barcodes, unit conversions, stock & expiry settings)
- [x] Fast Wholesale Meat Purchasing page (total kg + total IQD → auto IQD/kg, full/partial/credit, auto batch & invoice)
- [x] Individual & Packaged Product Purchasing page (multi-line invoice, unit conversions, batch/expiry)
- [x] Purchase Invoices & Purchase Returns resources/services
- [x] Phase 2 tests passing (Acceptance Criteria #1, #2, #3, purchase returns, idempotency, balanced journals)

## Phase 3: Inventory Management
- [x] Migrations & models: `inventory_batches`, `stock_movements`, `stock_counts`, `stock_count_items`
- [x] `StockService` (perpetual weighted-average costing, FEFO batch deduction, negative stock prevention, `lockForUpdate()`)
- [ ] Physical stock counts & approval-gated inventory adjustments UI/service
- [x] Low-stock badge, expiry highlighting, inventory batches & stock movement ledger views
- [x] Core Phase 3 FEFO & negative stock tests passing (Acceptance Criterion #2)

## Phase 4: Retail POS & Customer Display
- [x] Migrations & models: `sales`, `sale_items`, `held_orders`, `cash_registers`, `cash_register_sessions`
- [x] Fullscreen `/pos` touchscreen Livewire + Alpine.js interface (auto-focused barcode, weighing-scale barcode parser, fractional weight, quick meat buttons, cart, discounts, hold/resume, shortcuts, idempotent checkout, cash/card/transfer/mixed)
- [x] Cashier shift open/close & cash discrepancy service (`CashRegisterService`)
- [x] 80mm thermal receipt print template (`/receipt/{sale}`)
- [x] `/customer-display/{terminal}` real-time display (strict public DTO, per-terminal channel isolation)
- [x] Phase 4 tests passing (Acceptance Criteria #2, #20, #21, #23)

## Phase 5: Wholesale Sales & Restaurant Management
- [x] Migrations & models: `customer_groups`, `customers`, `customer_product_prices`, `customer_price_history`, `deliveries`, `sale_returns`, `sale_return_items`, `credit_notes`, `credit_note_items`, `invoice_revisions`
- [x] Restaurant & Wholesale Customer Resource (`CustomerResource` with agreed prices & live debt badge)
- [x] Dedicated Wholesale Sales invoice page (`WholesaleSalePage` with live debt header, 3-tier automatic customer pricing, all 7 payment options with live preview)
- [x] Immutable historical invoice snapshots, invoice duplication as draft, auditable sales returns (resellable vs. non-resellable returned meat)
- [x] Phase 5 tests passing (Acceptance Criteria #4, #5, #6, #7, #8, #9, #10, #14, #15, #16)

## Phase 6: Debt Management & Statements
- [x] Migrations & models: `customer_payments`, `payment_allocations`, `supplier_payments`, `supplier_payment_allocations`, `customer_ledger_entries`, `supplier_ledger_entries`
- [x] Dedicated Debt Dashboard (`CustomerDebtDashboardPage` with KPIs & indebted restaurants)
- [x] Detailed Debt Account with Purchased Products (expandable invoices + aggregated outstanding products view, strict invoice-level partial payment integrity)
- [x] Standalone Receive Customer Payment (`ReceivePaymentPage`) & Supplier Payment (`SupplierPaymentService`)
- [x] 3 Customer Statement types (Summary, Detailed, Outstanding Debt) with A4 print view (`/statement/{customer}/{type}`)
- [x] Invoice-due-date Debt Aging engine (`StatementService::debtAging`)
- [x] Phase 6 tests passing (Acceptance Criteria #11, #12, #13, #24)

## Phase 7: Production, Cutting & Waste
- [x] Migrations & models: `recipes`, `recipe_items`, `production_batches`, `production_inputs`, `production_outputs`, `wastages`
- [x] `ProductionService`: batch production (actual ingredient consumption, actual output, yield %, cost per kg)
- [x] Anti-double-deduction architecture (selling pre-manufactured kebab deducts finished kebab stock only)
- [x] Bulk meat cutting & yield reconciliation (outputs + waste === input weight)
- [x] Waste & Losses tracking (embedded production loss never double-counted; standalone waste posts Dr 5100 / Cr 1200)
- [x] Phase 7 tests passing (Acceptance Criteria #17, #18, #19)

## Phase 8: Finance, Accounting, Reports & Dashboard
- [x] Migrations, models & seeders: `expense_categories` (14 categories), `expenses`, `financial_transactions`, `journal_entries`, `journal_entry_lines`
- [x] `ExpenseService` (operating expenses vs. capital equipment vs. owner withdrawals; neutral account transfers)
- [x] Double-entry `JournalService` wired across all confirmed transactions + `FinancialReportService` P&L & Reconciliation report (`ProfitAndLossPage`)
- [x] Real-data Dashboard KPI Widget (`ErpStatsOverviewWidget` — zero hardcoded values, profit hidden from unauthorized roles)
- [x] Phase 8 tests passing (Acceptance Criteria #22, #25)

## Phase 9: Finalization, Hardware, Security & Backups
- [x] Weighing-scale barcode parser & 80mm thermal / A4 statement print templates
- [x] `BackupService` + `BackupsPage` (create, list, inspect & restore verified database snapshots)
- [x] Server-side RBAC policies & customer display channel isolation verified
- [x] Phase 9 tests passing (Acceptance Criterion #26 + full 25-test / 164-assertion suite passing)

---

## Phase 10: Live Currency Conversion, Dashboard Upgrade & Admin UI Completion
- [x] Baseline verified (25/25 tests, 164 assertions) & font switched globally to **IBM Plex Sans Arabic**
- [x] `exchange_rates` table & non-destructive multi-currency columns migrated on MariaDB
- [x] `ExchangeRateService` (DinarLive Erbil API, `/ 100` BCMath normalization, caching, lock, cooldown, stale detection, deduplication)
- [x] `php artisan exchange-rates:refresh` command + 2-hour scheduler in `routes/console.php`
- [x] USD/IQD conversion integrated into `BulkMeatPurchaseService`, `PackagedPurchaseService`, `ExpenseService`, `SupplierPaymentService`, and `RetailPosService` (mixed IQD+USD) with historical rate protection
- [x] Dashboard upgraded with **Open POS (`کردنەوەی POS`)** button, live `ExchangeRateWidget`, localized Kurdish/English/Arabic KPIs, language switcher (`کوردی` / `English` / `العربية`), and real-data charts
- [x] Missing Filament UI completed: `ExpenseResource`, `ExchangeRateResource`, `RecipeResource`, `ProductionBatchResource`, `WastageResource`, `StockCountResource`, `DeliveryResource`, `SupplierPaymentPage`
- [x] mPDF (RTL PDF) & OpenSpout (`.xlsx`) report downloads (`/reports/export/{report}/{format}`)
- [x] Phase 10 automated tests + live DinarLive smoke test passing (**30/30 tests, 222 assertions**)
- [x] Documentation updated (`05-live-exchange-rate-integration.md`, `06-phase-10-implementation.md`, `CHECKLIST.md`)

---

## Phase 11: MERON ERP Daily Operations, Shared Meat Pools, Advanced POS & Reporting
- [x] MERON branding (`#A31621` primary accent) + 12 permission-gated Kurdish quick actions on Dashboard + fast Dashboard Expense modal
- [x] Three meat purchasing categories (`market`, `butcher`, `clean_meat`) with live-weight separation (`is_yield_processed`), capitalized direct acquisition expenses, and searchable seller autocomplete (`SellerLookupService`) with automatic lightweight supplier creation on credit
- [x] Accounts Payable (`قەرزی خۆمان` / `AccountsPayablePage`) + direct purchase settlements & printable receipts
- [x] Shared meat stock pools (`meat_stock_pools` + `MeatStockPoolService`) deducting across cuts without duplication, mutually exclusive with individually tracked processed cuts
- [x] Inventory Pools Dashboard (`مەخزەن` / `InventoryDashboardPage`) + one-click live-animal yield recording
- [x] Quick Selling Price Management (`گۆڕینی نرخ` / `QuickPriceManagementPage` + `SellingPriceService` + `product_price_histories`)
- [x] POS optional customer name (`ناوی کڕیار (ئارەزوومەندانە)`), fixed/% item & invoice discounts with cashier limits & proportional line allocation, inline price edit, auto-print dispatch & retry, and `پسووڵەکانی من` modal
- [x] Dual-currency IQD/USD receipts & A4 invoices (`/receipt/{sale}`, `/wholesale-invoice/{sale}`, `/purchase-receipt/{purchase}`) using preserved historical rates
- [x] Auditable invoice correction (`InvoiceCorrectionService`), server-side 24-hour cashier policy (`SalePolicy`, `PurchasePolicy`), returns/exchanges (`SaleReturnService`), and `مێژووی دەستکاریکردن` History tab on `SaleResource` & `PurchaseResource`
- [x] Centralized Reports Center (`ڕاپۆرتەکان` / `ReportsCenterPage`) + Profit & Loss per KG (`ProfitabilityPerKgService` / `ProfitabilityPerKgPage`) + Kurdish RTL mPDF & OpenSpout `.xlsx` exports
- [x] Phase 11 automated tests + full regression suite passing (**41/41 tests, 321 assertions**)
- [x] Documentation updated (`07-phase-11-daily-operations.md`, `CHECKLIST.md`)
