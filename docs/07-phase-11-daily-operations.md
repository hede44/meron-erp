# Phase 11 — MERON ERP Daily Operations, Shared Meat Pools, Advanced POS & Reporting

## 1. Branding & Daily Quick Actions
- **Primary Brand Color**: `#A31621` configured in `AdminPanelProvider` (`Color::hex('#A31621')`), `CoreFoundationSeeder`, `erp-custom.css`, and PDF/A4 print templates.
- **Dashboard Quick Actions** (`DashboardQuickActionsWidget`): Displays 12 large permission-gated daily operation buttons (`فرۆشتن (POS)`, `کڕین لە مەیدان`, `کڕین لە قەساب`, `کڕینی گۆشتی سافی`, `خەرجییەکان`, `قەرز وەرگرتنەوە`, `حیسابی چێشتخانەکان`, `قەرزی خۆمان`, `گۆڕینی نرخ`, `مەخزەن`, `پسووڵەکان`, `ڕاپۆرتەکان`) plus a fast Dashboard **Quick Expense** modal (`ExpenseService`).

## 2. Database Migrations (Phase 11)
1. `2026_12_19_100001_create_meat_stock_pools_table.php`
   - Creates `meat_stock_pools` (`POOL-LAMB`, `POOL-SHEEP`, `POOL-VEAL`, `POOL-BEEF`, `POOL-CHICKEN`).
   - Adds `meat_stock_pool_id` and `inventory_mode` (`individual` | `shared_pool`) on `products`.
   - Adds `meat_stock_pool_id` on `inventory_batches` and `stock_movements` with FEFO indexes.
2. `2026_12_19_100002_add_phase11_operations_columns.php`
   - Adds `is_lightweight` on `suppliers`.
   - Extends `purchases` (`purchase_category`, `seller_name`, `seller_phone`, `meat_stock_pool_id`, `animal_count`, `live_weight_kg`, `carcass_weight_kg`, `usable_weight_kg`, `is_yield_processed`, `transportation_cost`, `preparation_cost`, `other_acquisition_cost`, `acquisition_expenses_total`, `receipt_path`, `is_locked`, `correction_of_purchase_id`, `corrected_by_purchase_id`, `revision_number`).
   - Creates `purchase_revisions` and `product_price_histories`.
   - Extends `sales` & `sale_items` (`customer_free_name`, `invoice_discount_type`, `invoice_discount_value`, `invoice_discount_amount`, `discount_approved_by`, `is_locked`, `correction_of_sale_id`, `corrected_by_sale_id`, `revision_number`, `print_attempts`, `last_printed_at`, `discount_type`, `discount_value`, `allocated_invoice_discount`, `price_override_reason`).
   - Extends `sale_returns` (`exchange_sale_id`, `refund_currency`, `applied_exchange_rate`) and `pos_terminals` (`default_printer_name`, `silent_print_bridge_url`, `auto_print_receipt`).

## 3. Shared Meat Stock Pools & Purchasing Rules
- **Mutual Exclusivity**: Products with `inventory_mode = 'shared_pool'` read stock (`StockService::currentStock`) and deduct FEFO batches (`StockService::deductStockFefo`) from their parent `MeatStockPool`, recording the specific sold cut's `product_id` in `stock_movements`. Individually tracked cuts (`inventory_mode = 'individual'`) from `meat_cutting` use only their own batches (`meat_stock_pool_id IS NULL`), preventing duplicate stock or double deduction.
- **Market Purchases (`market`)**: When only `live_weight_kg` is entered, `is_yield_processed` stays `false` and **never** enters saleable meat stock until slaughter/cutting yield (`MeatStockPoolService::recordMarketPurchaseYield`) records usable meat weight or cuts.
- **Clean Meat & Capitalized Costs (`clean_meat`, `butcher`)**: Direct `transportation_cost`, `preparation_cost`, and `other_acquisition_cost` capitalize into GL `1200 Inventory Asset` and increase unit cost/kg, **never** double-counting inside `6000 Operating Expenses`.
- **Seller Autocomplete**: `SellerLookupService` suggests prior sellers/butchers and suppliers; cash purchases require no supplier account, while credit purchases auto-create a non-duplicated lightweight supplier (`is_lightweight = true`).

## 4. POS Enhancements, Corrections, 24h Cashier Guard & Printing
- **Discounts & Price Override**: Supports fixed and percentage line/invoice discounts. Invoice-level discounts prorate into `sale_items.allocated_invoice_discount` for exact item profitability & return proration. Server-side limits enforce `pos.cashier_max_discount_percent` (default `5%`) and `pos.cashier_max_discount_iqd` (default `10,000 IQD`) unless the user holds `apply_unlimited_pos_discount` or manager approval.
- **Cashier 24h Restriction (`SalePolicy`)**: Cashiers may only correct invoices they created within `pos.cashier_edit_window_hours` (`24` hours), within their own branch, and before invoice lock. `InvoiceCorrectionService` performs atomic reversals (restoring stock, reversing financial/AR/GL entries, marking original `Reversed`, creating replacement revision + `InvoiceRevision` audit log).
- **80mm Thermal Printer & Silent Print Bridge Setup**:
  1. Standard browser printing uses the `/receipt/{sale}?auto=1` layout triggered inside POS via hidden iframe/print dialog after DB commit.
  2. For true unattended silent printing (no OS dialog), either configure Chrome/Edge in managed kiosk mode (`--kiosk-printing` with OS default set to your 80mm thermal printer) OR run a local print agent (e.g., QZ Tray / local Node/Python ESC-POS bridge listening on `http://127.0.0.1:9191/print`) and set **Default Printer Name** + **Optional Silent Print Bridge URL** under **Settings (`BusinessSettingsPage`)**. Failed bridge calls show a retry button without creating duplicate sales.

## 5. Verification Summary
- Automated tests (`cd erp && /opt/homebrew/bin/php artisan test`): **41 passed (321 assertions)**.
- MariaDB migrations & seeders (`migrate --force && db:seed --force`) verified cleanly.
