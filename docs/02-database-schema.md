# Meat Market ERP & POS — Database Schema & Entity Relationships

> **Engine**: InnoDB (`utf8mb4_unicode_ci`)
> **Money Columns**: `BIGINT` storing integer Iraqi Dinars (IQD) — zero floating-point arithmetic.
> **Quantity / Weight Columns**: `DECIMAL(14, 3)` (supports `0.001` kg = 1 gram precision).
> **Unit Cost Columns**: `DECIMAL(14, 4)` (prevents rounding drift during weighted-average & yield calculations; rounded to integer IQD on financial ledger posting).

---

## 1. High-Level Entity Relationship Diagram

```mermaid
erDiagram
    branches ||--o{ pos_terminals : has
    branches ||--o{ inventory_batches : holds
    branches ||--o{ sales : records
    branches ||--o{ purchases : records

    categories ||--o{ products : classifies
    units ||--o{ products : base_unit
    products ||--o{ product_barcodes : has
    products ||--o{ product_unit_conversions : converts
    products ||--o{ inventory_batches : tracked_in
    products ||--o{ stock_movements : moves

    suppliers ||--o{ purchases : supplies
    purchases ||--o{ purchase_items : contains
    purchases ||--o{ supplier_payment_allocations : settled_by
    suppliers ||--o{ supplier_payments : receives
    suppliers ||--o{ supplier_ledger_entries : ledger

    customers ||--o{ sales : buys
    customers ||--o{ customer_product_prices : agreed_prices
    customers ||--o{ customer_price_history : price_history
    customers ||--o{ customer_payments : pays
    customers ||--o{ customer_ledger_entries : ledger
    sales ||--o{ sale_items : contains
    sales ||--o{ payment_allocations : settled_by
    customer_payments ||--o{ payment_allocations : allocates

    recipes ||--o{ recipe_items : ingredients
    recipes ||--o{ production_batches : produces
    production_batches ||--o{ production_inputs : consumes
    production_batches ||--o{ production_outputs : yields

    chart_of_accounts ||--o{ journal_entry_lines : lines
    journal_entries ||--o{ journal_entry_lines : contains
    financial_accounts ||--o{ financial_transactions : records
    cash_registers ||--o{ cash_register_sessions : shifts
```

---

## 2. Core & System Tables

### `branches`
- `id` (PK), `code` (UNIQUE, varchar 20), `name_ckb`, `name_en`, `name_ar`, `phone`, `address`, `is_default` (bool), `is_active` (bool), `timestamps`

### `users`
- `id` (PK), `branch_id` (FK → `branches`), `name`, `email` (UNIQUE), `phone` (nullable), `password`, `locale` (default `'ckb'`), `numeral_system` (enum: `western`, `arabic`), `is_active` (bool), `two_factor_secret` (nullable), `two_factor_confirmed_at` (nullable), `last_login_at`, `remember_token`, `timestamps`
- Roles & permissions managed by Spatie Permission tables (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`).

### `pos_terminals`
- `id` (PK), `branch_id` (FK → `branches`), `uuid` (UNIQUE, char 36 — used for `/customer-display/{uuid}`), `code` (UNIQUE), `name`, `cash_register_id` (FK → `cash_registers`, nullable), `display_token` (varchar 64), `receipt_printer_config` (JSON, nullable), `scale_barcode_config` (JSON, nullable), `is_active` (bool), `timestamps`

### `settings`
- `id` (PK), `group` (varchar 64), `key` (varchar 100), `value` (longText / JSON), `type` (varchar 32), `timestamps`
- UNIQUE(`group`, `key`)

### `invoice_sequences`
- `id` (PK), `branch_id` (FK → `branches`), `type` (enum: `RT`, `WS`, `PU`, `PAY`, `SP`, `EXP`, `CN`, `PR`, `SR`, `PB`), `prefix` (varchar 16), `current_number` (unsignedBigInteger, default 0), `padding` (tinyInteger, default 6), `timestamps`
- UNIQUE(`branch_id`, `type`) — locked with `SELECT ... FOR UPDATE` on invoice confirmation.

### `activity_logs`
- `id` (PK), `log_name`, `description`, `subject_type`, `subject_id`, `event`, `causer_type`, `causer_id`, `properties` (JSON: `old`, `attributes`, `ip`, `user_agent`), `batch_uuid`, `created_at`, `updated_at`
- Indexes: (`subject_type`, `subject_id`), (`causer_type`, `causer_id`), `created_at`.

---

## 3. Product & Catalog Tables

### `categories`
- `id` (PK), `parent_id` (FK → `categories`, nullable), `slug` (UNIQUE), `name_ckb`, `name_en`, `name_ar`, `sort_order` (int), `image_path` (nullable), `is_active` (bool), `timestamps`

### `units`
- `id` (PK), `code` (UNIQUE: `kg`, `g`, `pcs`, `pkg`, `ctn`), `name_ckb`, `name_en`, `name_ar`, `symbol_ckb`, `symbol_en`, `is_weight` (bool), `allow_decimal` (bool), `timestamps`

### `products`
- `id` (PK), `sku` (UNIQUE), `primary_barcode` (nullable, INDEX), `name_ckb`, `name_en`, `name_ar`, `category_id` (FK → `categories`), `subcategory_id` (FK → `categories`, nullable), `brand` (nullable), `product_type` (enum: `weight_based`, `piece_based`, `package_based`, `carton_based`, `raw_material`, `manufactured`, `frozen`, `service`)
- `base_unit_id` (FK → `units`), `default_purchase_unit_id` (FK → `units`), `default_selling_unit_id` (FK → `units`)
- `average_cost` (DECIMAL 14,4 — perpetual weighted average per base unit), `last_purchase_cost` (DECIMAL 14,4)
- `retail_price` (BIGINT IQD per base unit), `wholesale_price` (BIGINT IQD per base unit), `min_selling_price` (BIGINT IQD per base unit)
- `min_stock_level` (DECIMAL 14,3), `track_inventory` (bool), `track_expiry` (bool), `track_batches` (bool), `is_made_to_order` (bool), `recipe_id` (FK → `recipes`, nullable), `show_in_pos_quick` (bool), `image_path` (nullable), `is_active` (bool), `notes` (text, nullable), `timestamps`, `softDeletes`
- Indexes: `category_id`, `product_type`, `is_active`, `show_in_pos_quick`.

### `product_barcodes`
- `id` (PK), `product_id` (FK → `products`), `barcode` (UNIQUE), `unit_id` (FK → `units`, nullable), `is_scale_code` (bool, default false), `scale_plu_code` (varchar 16, nullable, INDEX), `timestamps`

### `product_unit_conversions`
- `id` (PK), `product_id` (FK → `products`), `from_unit_id` (FK → `units`), `to_base_factor` (DECIMAL 14,4 — e.g. 1 carton = `20.0000` packages; 1 kg = `1000.0000` g), `is_purchase_allowed` (bool), `is_sale_allowed` (bool), `timestamps`
- UNIQUE(`product_id`, `from_unit_id`)

---

## 4. Purchasing & Supplier Tables

### `suppliers`
- `id` (PK), `code` (UNIQUE), `name`, `contact_person`, `phone`, `email` (nullable), `address` (nullable), `credit_terms_days` (int, default 0), `opening_balance` (BIGINT IQD, default 0), `status` (enum: `active`, `inactive`, `blocked`), `notes` (text, nullable), `timestamps`, `softDeletes`

### `purchases`
- `id` (PK), `branch_id` (FK → `branches`), `invoice_number` (UNIQUE, nullable until confirmed), `supplier_invoice_number` (nullable), `supplier_id` (FK → `suppliers`, nullable for walk-in meat bulk purchase), `purchase_mode` (enum: `bulk_meat`, `packaged_individual`), `status` (enum: `draft`, `confirmed`, `cancelled`, `reversed`)
- `purchase_date` (date), `due_date` (date, nullable)
- `subtotal_amount` (BIGINT IQD), `discount_amount` (BIGINT IQD, default 0), `total_amount` (BIGINT IQD), `paid_amount` (BIGINT IQD, default 0), `remaining_amount` (BIGINT IQD, default 0), `payment_status` (enum: `unpaid`, `partial`, `paid`)
- `financial_account_id` (FK → `financial_accounts`, nullable), `journal_entry_id` (FK → `journal_entries`, nullable)
- `created_by` (FK → `users`), `confirmed_by` (FK → `users`, nullable), `confirmed_at` (timestamp, nullable), `notes` (text, nullable), `idempotency_key` (UNIQUE, nullable), `timestamps`
- Indexes: (`supplier_id`, `status`, `payment_status`), `purchase_date`, `due_date`.

### `purchase_items`
- `id` (PK), `purchase_id` (FK → `purchases`), `product_id` (FK → `products`), `product_name_snapshot`, `unit_id` (FK → `units`), `quantity` (DECIMAL 14,3), `conversion_factor` (DECIMAL 14,4), `base_quantity` (DECIMAL 14,3), `unit_cost` (DECIMAL 14,4), `base_unit_cost` (DECIMAL 14,4), `discount_amount` (BIGINT IQD, default 0), `line_total` (BIGINT IQD), `batch_number` (nullable), `expiry_date` (date, nullable), `supplier_product_code` (nullable), `timestamps`

### `purchase_returns` & `purchase_return_items`
- `purchase_returns`: `id`, `branch_id`, `return_number` (UNIQUE), `purchase_id` (FK → `purchases`), `supplier_id` (FK → `suppliers`), `return_date`, `total_amount` (BIGINT), `refund_method` (enum: `supplier_credit`, `cash_refund`), `financial_account_id` (nullable), `status` (`draft`, `confirmed`), `reason`, `journal_entry_id`, `created_by`, `timestamps`
- `purchase_return_items`: `id`, `purchase_return_id`, `purchase_item_id`, `product_id`, `inventory_batch_id` (nullable), `base_quantity` (DECIMAL 14,3), `unit_cost` (DECIMAL 14,4), `line_total` (BIGINT), `timestamps`

---

## 5. Inventory Tables

### `inventory_batches`
- `id` (PK), `branch_id` (FK → `branches`), `product_id` (FK → `products`), `batch_number` (varchar 64), `source_type` (enum: `purchase`, `production`, `cutting`, `opening_stock`, `sales_return`, `adjustment`), `source_id` (unsignedBigInteger, nullable)
- `received_date` (date), `expiry_date` (date, nullable)
- `initial_quantity` (DECIMAL 14,3), `remaining_quantity` (DECIMAL 14,3), `unit_cost` (DECIMAL 14,4)
- `status` (enum: `active`, `depleted`, `expired`, `quarantined`), `timestamps`
- Indexes: (`branch_id`, `product_id`, `status`, `expiry_date`, `received_date`) — optimized for FEFO locking.

### `stock_movements`
- `id` (PK), `branch_id` (FK → `branches`), `product_id` (FK → `products`), `inventory_batch_id` (FK → `inventory_batches`, nullable)
- `movement_type` (enum: `purchase`, `retail_sale`, `wholesale_sale`, `production_input`, `production_output`, `cutting_input`, `cutting_output`, `purchase_return`, `sales_return`, `waste`, `adjustment`, `transfer_in`, `transfer_out`, `opening_stock`)
- `quantity_change` (DECIMAL 14,3 — positive IN, negative OUT), `balance_after` (DECIMAL 14,3)
- `unit_cost` (DECIMAL 14,4), `total_cost` (BIGINT IQD)
- `reference_type` (varchar 64), `reference_id` (unsignedBigInteger), `notes` (nullable), `created_by` (FK → `users`), `created_at` (timestamp)
- Indexes: (`branch_id`, `product_id`, `created_at`), (`reference_type`, `reference_id`), `movement_type`.

### `stock_counts` & `stock_count_items`
- `stock_counts`: `id`, `branch_id`, `count_number` (UNIQUE), `count_date`, `status` (`draft`, `pending_approval`, `approved`, `rejected`), `created_by`, `approved_by` (nullable), `approved_at`, `notes`, `timestamps`
- `stock_count_items`: `id`, `stock_count_id`, `product_id`, `inventory_batch_id` (nullable), `system_quantity` (DECIMAL 14,3), `counted_quantity` (DECIMAL 14,3), `variance_quantity` (DECIMAL 14,3), `unit_cost` (DECIMAL 14,4), `variance_value` (BIGINT), `reason`, `timestamps`

---

## 6. Customers, Pricing, Sales & Invoices Tables

### `customer_groups`
- `id` (PK), `name_ckb`, `name_en`, `name_ar`, `default_discount_percent` (DECIMAL 5,2), `timestamps`

### `customers`
- `id` (PK), `code` (UNIQUE), `customer_group_id` (FK → `customer_groups`, nullable), `customer_type` (enum: `restaurant`, `hotel`, `wholesale_business`, `retail_walkin`)
- `business_name`, `contact_person` (nullable), `phone`, `address` (nullable)
- `credit_limit` (BIGINT IQD, default 0), `payment_terms_days` (int, default 0), `opening_balance` (BIGINT IQD, default 0)
- `status` (enum: `active`, `on_hold`, `blocked`, `inactive`), `notes` (text, nullable), `timestamps`, `softDeletes`

### `customer_product_prices` (Agreed Contract Prices)
- `id` (PK), `customer_id` (FK → `customers`), `product_id` (FK → `products`), `agreed_price` (BIGINT IQD), `effective_from` (date, nullable), `effective_to` (date, nullable), `updated_by` (FK → `users`), `notes` (nullable), `timestamps`
- UNIQUE(`customer_id`, `product_id`)

### `customer_price_history`
- `id` (PK), `customer_id` (FK → `customers`), `product_id` (FK → `products`), `sale_id` (FK → `sales`), `sale_item_id` (FK → `sale_items`), `unit_price` (BIGINT IQD), `previous_price` (BIGINT IQD, nullable), `sold_at` (timestamp), `created_by` (FK → `users`), `timestamps`
- Index: (`customer_id`, `product_id`, `sold_at` DESC) — O(1) lookup for last confirmed price.

### `sales`
- `id` (PK), `branch_id` (FK → `branches`), `pos_terminal_id` (FK → `pos_terminals`, nullable), `cash_register_session_id` (FK → `cash_register_sessions`, nullable)
- `invoice_number` (UNIQUE, nullable until confirmed), `channel` (enum: `retail_pos`, `wholesale`), `status` (enum: `draft`, `confirmed`, `cancelled`, `reversed`)
- `customer_id` (FK → `customers`, nullable for walk-in retail)
- **Immutable Customer & Business Snapshots**: `customer_name_snapshot`, `customer_phone_snapshot`, `customer_address_snapshot`, `business_snapshot` (JSON)
- `sale_date` (timestamp), `due_date` (date, nullable)
- `subtotal_amount` (BIGINT), `discount_amount` (BIGINT), `total_amount` (BIGINT), `total_cogs` (BIGINT)
- **Immutable Issue-Time Account Snapshots**: `previous_balance_at_issue` (BIGINT), `payment_received_at_issue` (BIGINT), `remaining_balance_at_issue` (BIGINT)
- **Live Settlement Tracking**: `paid_amount` (BIGINT, default 0), `remaining_amount` (BIGINT, default 0), `payment_status` (enum: `unpaid`, `partial`, `paid`)
- `payment_option` (enum: `credit`, `partial`, `current_only`, `current_plus_old`, `full_settlement`, `custom_allocation`, `advance_credit`, `pos_cash`, `pos_card`, `pos_transfer`, `pos_mixed`)
- `received_cash` (BIGINT, default 0), `change_amount` (BIGINT, default 0)
- `journal_entry_id` (FK → `journal_entries`, nullable), `reversed_sale_id` (FK → `sales`, nullable)
- `created_by` (FK → `users`), `confirmed_by` (FK → `users`, nullable), `confirmed_at` (timestamp, nullable), `notes` (text, nullable), `idempotency_key` (UNIQUE, nullable), `timestamps`
- Indexes: (`customer_id`, `status`, `payment_status`, `due_date`), (`channel`, `status`, `sale_date`), `invoice_number`.

### `sale_items`
- `id` (PK), `sale_id` (FK → `sales`), `product_id` (FK → `products`)
- **Immutable Product Snapshots**: `product_name_snapshot`, `sku_snapshot`, `barcode_snapshot`, `unit_name_snapshot`
- `unit_id` (FK → `units`), `quantity` (DECIMAL 14,3), `conversion_factor` (DECIMAL 14,4), `base_quantity` (DECIMAL 14,3)
- `unit_price` (BIGINT IQD), `suggested_price` (BIGINT IQD, nullable), `price_source` (enum: `last_customer_price`, `agreed_price`, `default_wholesale`, `retail`, `manual_override`)
- `unit_cost_snapshot` (DECIMAL 14,4), `total_cogs` (BIGINT IQD)
- `discount_amount` (BIGINT IQD, default 0), `line_total` (BIGINT IQD)
- `is_made_to_order_deducted` (bool, default false), `timestamps`

### `sale_returns`, `sale_return_items`, `credit_notes`, `credit_note_items`, `invoice_revisions`
- `sale_returns`: `id`, `branch_id`, `return_number` (UNIQUE), `sale_id`, `customer_id`, `return_date`, `total_amount` (BIGINT), `total_cogs_reversed` (BIGINT), `refund_method` (`customer_credit`, `cash_refund`), `financial_account_id`, `status`, `reason`, `journal_entry_id`, `created_by`, `timestamps`
- `sale_return_items`: `id`, `sale_return_id`, `sale_item_id`, `product_id`, `base_quantity` (DECIMAL 14,3), `unit_price` (BIGINT), `unit_cost_snapshot` (DECIMAL 14,4), `line_total` (BIGINT), `is_resellable` (bool — **false for non-resellable returned meat → routed to waste/quarantine, NOT saleable stock**), `timestamps`
- `credit_notes` & `credit_note_items`: formal `CN-000001` adjustments referencing `sale_id` with full snapshot & `journal_entry_id`.
- `invoice_revisions`: `id`, `sale_id`, `revision_number`, `reason`, `before_snapshot` (JSON), `after_snapshot` (JSON), `created_by`, `created_at`.

### `held_orders` & `deliveries`
- `held_orders`: `id`, `branch_id`, `pos_terminal_id`, `reference_label`, `customer_id` (nullable), `cart_payload` (JSON), `held_by` (FK → `users`), `expires_at`, `timestamps`
- `deliveries`: `id`, `branch_id`, `sale_id` (FK → `sales`), `customer_id` (FK → `customers`), `driver_name`, `driver_phone`, `vehicle_info`, `delivery_address`, `status` (`pending`, `dispatched`, `delivered`, `failed`), `dispatched_at`, `delivered_at`, `notes`, `timestamps`

---

## 7. Debt, Payments & Sub-Ledger Tables

### `customer_payments` & `payment_allocations`
- `customer_payments`: `id`, `branch_id`, `receipt_number` (UNIQUE `PAY-000001`), `customer_id` (FK → `customers`), `payment_date` (timestamp), `amount` (BIGINT IQD), `unallocated_advance_amount` (BIGINT IQD, default 0), `payment_method` (enum: `cash`, `card`, `bank_transfer`, `mixed`), `financial_account_id` (FK → `financial_accounts`), `cash_register_session_id` (nullable), `allocation_mode` (enum: `auto_oldest`, `manual`, `current_invoice`, `advance_only`), `status` (`confirmed`, `reversed`), `journal_entry_id`, `received_by` (FK → `users`), `notes`, `idempotency_key` (UNIQUE, nullable), `timestamps`
- `payment_allocations`: `id`, `customer_payment_id` (FK → `customer_payments`), `sale_id` (FK → `sales`), `sale_item_id` (FK → `sale_items`, nullable — **only set if explicit line-level allocation exists**), `allocated_amount` (BIGINT IQD), `timestamps`
- Indexes: (`sale_id`), (`customer_payment_id`).

### `supplier_payments` & `supplier_payment_allocations`
- `supplier_payments`: `id`, `branch_id`, `receipt_number` (UNIQUE `SP-000001`), `supplier_id`, `payment_date`, `amount` (BIGINT), `payment_method`, `financial_account_id`, `allocation_mode`, `status`, `journal_entry_id`, `paid_by`, `notes`, `idempotency_key` (UNIQUE, nullable), `timestamps`
- `supplier_payment_allocations`: `id`, `supplier_payment_id`, `purchase_id`, `allocated_amount` (BIGINT), `timestamps`

### `customer_ledger_entries` & `supplier_ledger_entries`
- `customer_ledger_entries`: `id`, `branch_id`, `customer_id`, `entry_date` (timestamp), `entry_type` (`opening_balance`, `sale`, `payment`, `advance_credit`, `advance_applied`, `sale_return`, `credit_note`, `reversal`), `reference_type`, `reference_id`, `reference_number`, `debit` (BIGINT — increases receivable), `credit` (BIGINT — reduces receivable / creates advance), `running_balance` (BIGINT), `journal_entry_id`, `created_by`, `created_at`
- `supplier_ledger_entries`: symmetric (`credit` increases payable, `debit` reduces payable).
- Indexes: (`customer_id`, `entry_date`, `id`) and (`supplier_id`, `entry_date`, `id`).

---

## 8. Production, Cutting & Waste Tables

### `recipes` & `recipe_items`
- `recipes`: `id`, `output_product_id` (FK → `products`), `name_ckb`, `name_en`, `name_ar`, `expected_yield_quantity` (DECIMAL 14,3), `is_made_to_order_default` (bool), `is_active` (bool), `notes`, `timestamps`
- `recipe_items`: `id`, `recipe_id` (FK → `recipes`), `ingredient_product_id` (FK → `products`), `quantity` (DECIMAL 14,3), `unit_id` (FK → `units`), `timestamps`

### `production_batches`, `production_inputs`, `production_outputs`
- `production_batches`: `id`, `branch_id`, `batch_number` (UNIQUE `PB-000001`), `batch_type` (enum: `processing`, `meat_cutting`), `recipe_id` (FK → `recipes`, nullable), `production_date`, `total_input_weight` (DECIMAL 14,3), `total_output_weight` (DECIMAL 14,3), `waste_weight` (DECIMAL 14,3), `yield_percentage` (DECIMAL 6,2), `total_input_cost` (BIGINT), `cost_allocation_method` (enum: `by_weight`, `by_market_value`), `status` (`draft`, `confirmed`, `reversed`), `responsible_user_id` (FK → `users`), `journal_entry_id`, `notes`, `timestamps`
- `production_inputs`: `id`, `production_batch_id`, `product_id`, `inventory_batch_id` (nullable), `base_quantity` (DECIMAL 14,3), `unit_cost` (DECIMAL 14,4), `total_cost` (BIGINT), `timestamps`
- `production_outputs`: `id`, `production_batch_id`, `product_id`, `output_type` (enum: `finished_product`, `cut`, `by_product`), `base_quantity` (DECIMAL 14,3), `allocated_unit_cost` (DECIMAL 14,4), `allocated_total_cost` (BIGINT), `expiry_date` (date, nullable), `created_inventory_batch_id` (FK → `inventory_batches`, nullable), `timestamps`

### `wastages`
- `id` (PK), `branch_id`, `product_id`, `inventory_batch_id` (nullable), `production_batch_id` (nullable — when linked to production, marked `is_embedded_in_production_cost = true` to prevent double counting), `quantity` (DECIMAL 14,3), `unit_cost` (DECIMAL 14,4), `total_cost` (BIGINT), `reason` (enum: `spoiled`, `expired`, `cutting_loss`, `non_sellable_bones`, `damaged`, `weight_loss`, `inventory_discrepancy`, `non_resellable_return`), `is_embedded_in_production_cost` (bool, default false), `responsible_user_id` (FK → `users`), `wastage_date` (date), `journal_entry_id` (nullable), `notes`, `timestamps`

---

## 9. Finance & Double-Entry Accounting Tables

### `expense_categories` & `expenses`
- `expense_categories`: `id`, `name_ckb`, `name_en`, `name_ar`, `classification` (enum: `operating_expense`, `capital_equipment`, `owner_withdrawal`), `gl_account_id` (FK → `chart_of_accounts`), `is_active` (bool), `timestamps`
- `expenses`: `id`, `branch_id`, `expense_number` (UNIQUE `EXP-000001`), `expense_category_id`, `description`, `amount` (BIGINT), `expense_date` (date), `payment_method`, `financial_account_id`, `cash_register_session_id` (nullable), `is_recurring` (bool), `recurrence_interval` (nullable), `receipt_path` (nullable), `approval_status` (`pending`, `approved`, `rejected`), `approved_by` (nullable), `created_by`, `journal_entry_id`, `notes`, `timestamps`

### `financial_accounts`, `cash_registers`, `cash_register_sessions`, `financial_transactions`
- `financial_accounts`: `id`, `branch_id`, `name_ckb`, `name_en`, `name_ar`, `account_type` (`main_cash`, `pos_register`, `bank`, `card_clearing`, `other`), `gl_account_id` (FK → `chart_of_accounts`), `opening_balance` (BIGINT), `is_active` (bool), `timestamps`
- `cash_registers`: `id`, `branch_id`, `financial_account_id`, `name`, `is_active` (bool), `timestamps`
- `cash_register_sessions`: `id`, `cash_register_id`, `user_id` (cashier), `opened_at`, `closed_at` (nullable), `opening_balance` (BIGINT), `expected_closing_balance` (BIGINT, nullable), `actual_counted_cash` (BIGINT, nullable), `discrepancy_amount` (BIGINT, default 0), `discrepancy_approved_by` (nullable), `status` (`open`, `pending_approval`, `closed`), `notes`, `timestamps`
- `financial_transactions`: `id`, `branch_id`, `financial_account_id`, `cash_register_session_id` (nullable), `transaction_type` (`sale_receipt`, `debt_collection`, `supplier_payment`, `expense`, `refund`, `deposit`, `withdrawal`, `transfer_in`, `transfer_out`, `opening_balance`), `direction` (`in`, `out`), `amount` (BIGINT), `reference_type`, `reference_id`, `journal_entry_id`, `created_by`, `transaction_date`, `notes`, `timestamps`

### `chart_of_accounts`, `journal_entries`, `journal_entry_lines`
- `chart_of_accounts`: `id`, `code` (UNIQUE, e.g., `1000`, `1100`, `1200`, `2000`, `2100`, `3000`, `4000`, `5000`, `5100`, `6000`), `name_ckb`, `name_en`, `name_ar`, `category` (`asset`, `liability`, `equity`, `revenue`, `cogs`, `expense`), `normal_balance` (`debit`, `credit`), `is_system` (bool), `is_active` (bool), `timestamps`
- `journal_entries`: `id`, `branch_id`, `entry_number` (UNIQUE), `entry_date` (date), `description`, `reference_type`, `reference_id`, `status` (`posted`, `reversed`), `reversed_by_entry_id` (nullable), `created_by`, `timestamps`
- `journal_entry_lines`: `id`, `journal_entry_id` (FK → `journal_entries`), `account_id` (FK → `chart_of_accounts`), `debit` (BIGINT, default 0), `credit` (BIGINT, default 0), `customer_id` (nullable), `supplier_id` (nullable), `memo` (nullable), `timestamps`
- Composite index on `journal_entry_lines`: (`account_id`, `journal_entry_id`), (`customer_id`), (`supplier_id`).
