# Meat Market ERP & POS — Detailed Implementation Plan

> **Project**: Younis Meat Market ERP & POS (Erbil, Kurdistan Region, Iraq)
> **Application Root**: `erp/` (preserving existing repository files untouched)
> **Primary Language**: Kurdish Sorani (`ckb`, full RTL) | Secondary: English (`en`, LTR) | Optional: Arabic (`ar`, RTL)
> **Currency & Timezone**: Iraqi Dinar (`IQD`, integer minor units / 0 decimals) | `Asia/Baghdad`

---

## 1. Environment & Compatibility Verification Matrix

### Local Environment Status (Pre-Setup)
- Workspace inspected: root contains `filament/filament` source monorepo; preserved untouched.
- New Laravel application will be scaffolded inside `erp/`.
- Local macOS host requires installing PHP 8.3/8.4 (with `intl`, `bcmath`, `pdo_mysql`, `gd`/`imagick`, `zip`, `mbstring`), Composer 2.x, Node.js 20/22 LTS, npm, and MySQL 8.0+ / MariaDB 10.11+ (plus accepting Xcode CLI license for `git`).

### Target Technology Stack (Verify via Composer on Install)
| Layer | Package / Tool | Purpose |
|---|---|---|
| Runtime | PHP 8.3 / 8.4 (`ext-intl`, `ext-bcmath`, `ext-pdo_mysql`, `ext-gd`, `ext-zip`) | Core runtime |
| Framework | Laravel 12.x (latest stable) | Backend framework |
| Admin & UI | Filament 5.x (latest stable compatible with Laravel 12) + Livewire + Alpine.js + Tailwind CSS | Admin panel, forms, tables, widgets, actions |
| Database | MySQL 8.0+ or MariaDB 10.11+ (SQLite for fast unit tests; MySQL/MariaDB for full integration & locking tests) | Transactional storage with `InnoDB` & row locks |
| Real-time | `laravel/reverb` + `laravel-echo` + `pusher-js` | Real-time POS → Customer Display sync over local LAN |
| Authorization | Laravel Policies + `spatie/laravel-permission` | Server-side RBAC + granular financial/operational permissions |
| Audit Logging | `spatie/laravel-activitylog` (plus custom immutable financial audit metadata) | Employee action & before/after tracking |
| PDF Generation | `mpdf/mpdf` (or `spatie/laravel-pdf` / Browsershot) | Kurdish Sorani (`ckb`) & Arabic RTL shaping for A4 invoices, statements, reports |
| Excel Import/Export | `openspout/openspout` / `maatwebsite/excel` (verify Laravel 12 compat; fallback OpenSpout / Filament native export) | Exports & imports |
| Backups | `spatie/laravel-backup` | Automated scheduled local + optional encrypted off-site backups |
| Barcodes | `picqer/php-barcode-generator` | Code128 / EAN-13 barcode label generation |
| Testing | Pest PHP + `pestphp/pest-plugin-laravel` | Automated unit, feature, financial & concurrency tests |

---

## 2. Three-Interface Architecture

1. **Administration Panel (`/admin`)**
   - Filament Panel with collapsible RTL sidebar, light/dark mode, configurable business logo & brand palette.
   - Semantic colors: Emerald/Green (paid/success), Red (debts/overdue/critical), Amber (partial payments/low stock/expiry warnings).
   - 8 Navigation Groups (Kurdish Sorani primary, English & Arabic translated):
     1. Management — بەڕێوەبردن
     2. Purchases — کڕین
     3. Sales — فرۆشتن
     4. Customers — کڕیاران
     5. Debts — قەرزەکان
     6. Production — بەرهەمهێنان
     7. Finance — دارایی
     8. System — سیستەم
2. **Cashier POS Panel (`/pos`)**
   - Dedicated fullscreen Livewire + Alpine.js touchscreen interface (separate Filament panel or dedicated authenticated layout sharing session/auth).
   - Zero clutter: auto-focused barcode input, category tabs, product grid with images, quick-select fresh meat buttons, fractional weight input (`0.250`, `0.750`, `1.350` kg), weighing-scale embedded barcode parser, cart, discounts, hold/resume orders, idempotent checkout button, cash/card/transfer/mixed payment, 80mm thermal receipt print trigger, configurable keyboard shortcuts.
3. **Customer-Facing Display (`/customer-display/{terminal}`)**
   - Public/terminal-token-scoped read-only Livewire/Alpine view connected to a per-terminal Laravel Reverb channel (`pos-display.{terminal_uuid}`).
   - Strict data boundary: broadcasts **only** safe display DTOs (line item display name, qty/weight, unit, unit price, discount, line total, invoice total, received amount, change, status/promo state). Never transmits cost, profit, customer debt, or internal IDs.

---

## 3. Clean Application Structure (`erp/app/`)

```text
app/
├── Domain/
│   ├── Accounting/       # AccountType, JournalService, ReconciliationService
│   ├── Inventory/        # StockService, BatchService, CostingService, WeightBarcodeParser
│   ├── Purchasing/       # BulkMeatPurchaseService, PackagedPurchaseService, PurchaseReturnService
│   ├── Sales/            # RetailPosService, WholesaleSaleService, SaleReturnService, CreditNoteService, InvoiceSequenceService
│   ├── Pricing/          # CustomerPricingService (3-tier priority + price history)
│   ├── Debts/            # CustomerPaymentService, SupplierPaymentService, StatementService, DebtAgingService
│   ├── Production/       # ProductionBatchService, MeatCuttingService, WastageService
│   ├── Finance/          # ExpenseService, CashRegisterService, AccountTransferService
│   └── Reporting/        # DashboardMetricsService, ProfitAndLossService, ReportQueryServices
├── Enums/                # Backed enums with localized labels & Filament colors/icons
├── Models/               # Normalized Eloquent models with strict casts & scopes
├── Policies/             # Server-side authorization policies for all resources & sensitive actions
├── Events/               # PosDisplayUpdated, etc.
├── Filament/
│   ├── Resources/        # Thin CRUD resources delegating mutations to Domain Services
│   ├── Pages/            # Custom workflow pages (WholesaleMeatPurchase, WholesaleInvoice, ReceivePayment, DebtDashboard, ProfitAndLoss, Reports, Backups, Settings)
│   └── Widgets/          # Real-time KPI & Chart widgets driven by DashboardMetricsService
├── Livewire/
│   ├── Pos/              # Fullscreen PosTerminal component
│   └── Display/          # CustomerDisplay component
└── Support/              # Money (IQD formatter), NumeralConverter (Western/Arabic-Indic), LocaleHelper
```

---

## 4. Phased Delivery Roadmap

### Phase 1: Foundation
- Scaffold Laravel 12 + Filament 5 in `erp/`.
- Configure `Asia/Baghdad`, `IQD` money formatting, `ckb` (RTL), `en` (LTR), `ar` (RTL) localization, Kurdish-compatible fonts (`Vazirmatn` / `Noto Naskh Arabic` / `Rudaw`), language switcher, numeral preference.
- Install & configure Spatie Permission, Spatie Activitylog, Laravel Reverb, Spatie Backup.
- Implement 8 default roles (`Super Admin`, `Owner`, `Manager`, `Accountant`, `Cashier`, `Wholesale Sales Employee`, `Inventory Employee`, `Butcher / Production Employee`) and granular permissions + Policies.
- Create core migrations: `branches`, `users`, `settings`, `pos_terminals`, `chart_of_accounts`, `financial_accounts`, `invoice_sequences`, `activity_logs`.
- Seed default branch, chart of accounts, main cash account, roles, permissions, and super admin.
- Write Phase 1 tests (auth, RBAC, localization, settings, sequence generator).

### Phase 2: Products & Purchasing
- Migrations & models: `categories`, `units`, `products`, `product_barcodes`, `product_unit_conversions`, `suppliers`, `purchases`, `purchase_items`, `purchase_returns`, `purchase_return_items`.
- Unit conversion engine (e.g., 5 cartons × 20 packages = 100 base packages).
- **Wholesale Meat Purchasing** custom fast page: select meat product, optional supplier, total kg, total IQD price → auto-calculate IQD/kg, paid amount, cash/bank account, date, notes.
- **Individual / Packaged Product Purchasing**: multi-line invoice with barcode scan, product search, supplier codes, unit conversion, batch/expiry, inline quick product creation.
- Purchase returns with inventory & supplier ledger reversal.
- Phase 2 tests (Acceptance Criteria #1, #3, purchase returns, supplier debt creation).

### Phase 3: Inventory Management
- Migrations & models: `inventory_batches`, `stock_movements`, `stock_counts`, `stock_count_items`.
- `StockService`: perpetual weighted-average costing, FEFO batch selection, negative stock prevention, row-level locking (`lockForUpdate()`).
- Physical stock counts & approval-gated inventory adjustments.
- Low-stock & expiry alerts, inventory valuation report, stock movement ledger reconciliation.
- Phase 3 tests (Acceptance Criteria #2, FEFO deduction, negative stock block, weighted-average recalculation).

### Phase 4: Retail POS & Customer Display
- Migrations & models: `sales`, `sale_items`, `held_orders`, `cash_registers`, `cash_register_sessions`.
- Fullscreen `/pos` Livewire + Alpine.js terminal: barcode focus, USB scanner support, configurable weighing-scale barcode parser, fractional weight entry, hold/resume, idempotency token preventing double checkout, cash/card/transfer/mixed payment, 80mm thermal receipt print view.
- Cashier shift open/close with expected vs. counted cash & discrepancy approval.
- `/customer-display/{terminal}` synced via Laravel Reverb private/scoped terminal channel.
- Phase 4 tests (Acceptance Criteria #2, #20, #21, #23).

### Phase 5: Wholesale Sales & Restaurant Management
- Migrations & models: `customer_groups`, `customers`, `customer_product_prices`, `customer_price_history`, `deliveries`, `invoice_revisions`, `credit_notes`, `credit_note_items`, `sale_returns`, `sale_return_items`.
- Restaurant profile with all **12 required tabs** (Overview, All invoices, Outstanding invoices, Purchased products, Products in outstanding invoices, Product price history, Agreed prices, Payments, Account statement, Returns, Deliveries, Activity history).
- Dedicated **Wholesale Sales** interface: live customer debt/credit summary banner, 3-tier automatic pricing (last confirmed price → agreed price → default wholesale price), live price comparison, duplicate invoice as draft, all **7 payment options** with live pre-confirmation summary.
- Immutable historical snapshots on confirmed invoices + auditable returns/credit notes/reversals (distinguishing resellable vs. non-resellable returned meat).
- Phase 5 tests (Acceptance Criteria #4, #5, #6, #7, #8, #9, #10, #14, #15, #16).

### Phase 6: Debt Management & Statements
- Migrations & models: `customer_payments`, `payment_allocations`, `supplier_payments`, `supplier_payment_allocations`, `customer_ledger_entries`, `supplier_ledger_entries`.
- Dedicated **Debt Dashboard** (KPIs + filterable/exportable customer debt table with quick actions).
- **Detailed Debt Account with Purchased Products**: expandable unpaid/partial invoices + aggregated outstanding products view (strictly keeping invoice-level partial payments at invoice level unless explicit line-level allocation exists).
- Independent **Receive Payment** and **Supplier Payment** pages (oldest-first auto-allocation, manual selection, full/partial/advance credit, payment receipts).
- **3 Statement Types** (Summary, Detailed, Outstanding Debt) with accurate period opening balance, A4 print, PDF & Excel export.
- Invoice-due-date **Debt Aging** engine (Current, 1–30, 31–60, 61–90, 90+ days).
- Phase 6 tests (Acceptance Criteria #11, #12, #13, #24).

### Phase 7: Meat Processing, Production, Cutting & Waste
- Migrations & models: `recipes`, `recipe_items`, `production_batches`, `production_inputs`, `production_outputs`, `wastages`.
- Batch production (kebab, minced meat, burgers, sausages, marinated meats): actual ingredient consumption, actual output, yield %, production loss, unit cost calculation.
- Made-to-order POS/wholesale recipe deduction with guard preventing double deduction for pre-manufactured stock.
- Bulk meat cutting & yield conversion (e.g., 100 kg beef → cuts + bones + fat + waste reconciling to 100 kg) with configurable cost allocation.
- Waste & loss tracking with reason, responsible employee, financial valuation, and no double-counting of normal production loss.
- Phase 7 tests (Acceptance Criteria #17, #18, #19).

### Phase 8: Finance, Accounting, Reports & Dashboard
- Migrations & models: `expense_categories`, `expenses`, `financial_transactions`, `journal_entries`, `journal_entry_lines`.
- Expenses module (operating expenses vs. capital equipment vs. owner withdrawals; recurring expenses; receipt attachments; approval).
- Cash registers, bank accounts, card clearing accounts, account transfers (neutral to P&L).
- Double-entry `JournalService` enforcing `SUM(debit) === SUM(credit)` on every posted entry, integrated across all sales, purchases, payments, returns, production, waste, and expenses.
- Reconciliation report (Inventory GL vs. Batch Valuation, AR GL vs. Customer Sub-ledger, AP GL vs. Supplier Sub-ledger, Cash GL vs. Register/Bank Accounts).
- Full **Dashboard** with date-range selector, period comparison, all 19 KPIs, and all 12 charts from real confirmed data.
- All **30+ Reports** with filters, print, PDF, and Excel exports.
- Phase 8 tests (Acceptance Criteria #22, #25, P&L accuracy, reconciliation).

### Phase 9: Finalization, Hardware, Security & Backups
- Configurable hardware settings (weighing-scale barcode formats, 80mm thermal & A4 templates, optional local print bridge / ESC-POS & cash-drawer kick).
- Automated scheduled backups, retention policy, optional encrypted off-site sync, authorized UI backup & restore workflow.
- Security audit (rate limiting, 2FA, CSRF, policy coverage, display channel isolation).
- Performance optimization (eager loading, composite index review, query profiling).
- Deployment guide (local LAN shop server setup, UPS/power-loss MySQL durability, disaster recovery) and Kurdish/English user manual.
- Phase 9 tests (Acceptance Criteria #26 + full regression suite).
