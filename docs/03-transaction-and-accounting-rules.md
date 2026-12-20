# Financial, Accounting & Inventory Transaction Rules

This document defines the authoritative, non-negotiable business invariants enforced by the Domain Services inside `DB::transaction()` blocks.

---

## 1. Money & Quantity Precision Rules

1. **Money (IQD)**: Stored as signed/unsigned `BIGINT` integer IQD. Never use PHP `float` for money arithmetic; use integer arithmetic or `bcmath` for intermediate division/multiplication and round consistently (`round half up`) before persisting IQD totals.
2. **Weights & Quantities**: Stored as `DECIMAL(14, 3)` (milligram/gram resolution for kilograms, e.g., `0.250`, `0.750`, `1.350` kg). Arithmetic uses `bcmath` with scale 6 internally, rounded to scale 3 on base-unit quantities.
3. **Unit Costs**: Stored as `DECIMAL(14, 4)` so weighted average costs (e.g., `1,250,000 / 100 = 12,500.0000` IQD/kg) do not suffer premature rounding.

---

## 2. Inventory & Perpetual Weighted-Average Costing Rules

1. **Single Ledger Rule**: Stock quantities can **never** be mutated directly on `products`. Every stock change MUST pass through `StockService`, which creates an `inventory_batches` change AND a `stock_movements` ledger row atomically.
2. **Weighted-Average Cost Formula (on Stock IN)**:
   $$\text{NewAvgCost} = \frac{(\text{ExistingQty} \times \text{ExistingAvgCost}) + (\text{IncomingQty} \times \text{IncomingUnitCost})}{\text{ExistingQty} + \text{IncomingQty}}$$
3. **FEFO Batch Consumption (on Stock OUT)**:
   - Lock eligible active batches for `(branch_id, product_id)` with `remaining_quantity > 0` using `SELECT ... FOR UPDATE`, ordered by:
     `expiry_date IS NULL ASC, expiry_date ASC, received_date ASC, id ASC`.
   - If total available `remaining_quantity < requested_quantity`, throw `InsufficientStockException` (negative stock strictly prohibited).
   - Deduct sequentially across batches until `requested_quantity` is satisfied, marking depleted batches as `status = 'depleted'`.
   - Record COGS using the product's current perpetual weighted-average cost (preserved permanently in `sale_items.unit_cost_snapshot` and `sale_items.total_cogs`).
4. **Unit Conversion**:
   - `base_quantity = entered_quantity × conversion_factor`
   - Example: `5 cartons × 20 packages/carton = 100 packages`.
   - `base_unit_cost = entered_unit_cost / conversion_factor`.
5. **Bulk Meat Purchasing**:
   - User enters `total_weight_kg` and `total_purchase_price` (IQD).
   - System calculates `base_unit_cost = total_purchase_price / total_weight_kg` (e.g., `1,250,000 / 100 = 12,500.0000` IQD/kg).

---

## 3. Double-Entry Chart of Accounts & Journal Templates

Every posted `journal_entry` MUST satisfy:
$$\sum \text{debit} = \sum \text{credit} \quad (\text{and } \sum \text{debit} > 0)$$
Any imbalance throws `UnbalancedJournalException` and rolls back the database transaction.

### Core System Accounts
| Code | Account | Category | Normal Balance |
|---|---|---|---|
| `1010` | Cash on Hand / Main Cash | Asset | Debit |
| `1020` | POS Cash Registers | Asset | Debit |
| `1030` | Bank Accounts | Asset | Debit |
| `1040` | Card Payment Clearing | Asset | Debit |
| `1100` | Accounts Receivable (Customers) | Asset | Debit |
| `1200` | Inventory Asset | Asset | Debit |
| `1500` | Equipment & Fixed Assets | Asset | Debit |
| `2000` | Accounts Payable (Suppliers) | Liability | Credit |
| `2100` | Customer Advances / Unearned Credit | Liability | Credit |
| `3000` | Owner's Equity | Equity | Credit |
| `3100` | Owner Withdrawals / Drawings | Equity | Debit |
| `4000` | Retail Sales Revenue | Revenue | Credit |
| `4010` | Wholesale Sales Revenue | Revenue | Credit |
| `4100` | Sales Returns & Allowances | Revenue (Contra) | Debit |
| `5000` | Cost of Goods Sold (COGS) | COGS | Debit |
| `5100` | Inventory Waste & Shrinkage Loss | Expense/COGS | Debit |
| `6000` | Operating Expenses (Rent, Utilities, Salaries, etc.) | Expense | Debit |

### Mandatory Journal Entry Rules

1. **Inventory Purchase (Full Cash, Partial, or Credit)**:
   - Dr `1200 Inventory Asset` = `total_amount`
   - Cr `1010/1030 Cash/Bank` = `paid_amount` (if > 0)
   - Cr `2000 Accounts Payable` = `remaining_amount` (if > 0)
   - *Rule*: Inventory purchase is an **asset acquisition**, NEVER an operating expense.

2. **Retail or Wholesale Sale (Confirmed)**:
   - Revenue & Settlement leg:
     - Dr `1010/1020/1030/1040 Cash/Bank/Card` = `cash_received_for_this_sale`
     - Dr `2100 Customer Advances` = `advance_credit_applied` (if any)
     - Dr `1100 Accounts Receivable` = `unpaid_amount_of_sale` (if credit or partial)
     - Cr `4000/4010 Sales Revenue` = `net_total_amount`
   - COGS & Inventory leg:
     - Dr `5000 Cost of Goods Sold` = `total_cogs`
     - Cr `1200 Inventory Asset` = `total_cogs`
   - *Rule*: Credit sales recognize revenue at confirmation, NOT when debt is later collected.

3. **Customer Debt Payment (Standalone or Extra Amount Toward Old Debt)**:
   - Dr `1010/1020/1030/1040 Cash/Bank/Card` = `amount_received`
   - Cr `1100 Accounts Receivable` = `amount_allocated_to_invoices`
   - Cr `2100 Customer Advances` = `unallocated_excess_advance` (only with explicit confirmation)
   - *Rule*: Collecting old debt NEVER credits Sales Revenue (`4000/4010`) and creates zero profit.

4. **Supplier Debt Payment**:
   - Dr `2000 Accounts Payable` = `amount_paid`
   - Cr `1010/1030 Cash/Bank` = `amount_paid`
   - *Rule*: Paying supplier debt NEVER debits Operating Expenses (`6000`).

5. **Sales Return / Credit Note**:
   - Revenue reversal:
     - Dr `4100 Sales Returns & Allowances` = `return_total`
     - Cr `1100 Accounts Receivable` (or `1010 Cash` if refunded in cash) = `return_total`
   - Inventory leg:
     - If `is_resellable = true`:
       - Dr `1200 Inventory Asset` = `returned_cogs`
       - Cr `5000 Cost of Goods Sold` = `returned_cogs`
     - If `is_resellable = false` (spoiled/non-resellable returned meat):
       - **Do NOT add back to saleable inventory.**
       - Record a `wastages` entry (`reason = non_resellable_return`).
       - Dr `5100 Inventory Waste & Shrinkage Loss` = `returned_cogs`
       - Cr `5000 Cost of Goods Sold` = `returned_cogs`

6. **Production Batch & Meat Cutting**:
   - Dr `1200 Inventory Asset` (Finished / Cut outputs) = `total_input_cost`
   - Cr `1200 Inventory Asset` (Raw inputs consumed) = `total_input_cost`
   - Normal production loss (e.g., 13 kg input → 12.5 kg kebab + 0.5 kg loss): total input cost is absorbed by the 12.5 kg actual output (`unit_cost = total_input_cost / 12.5`). The 0.5 kg loss is recorded in `wastages` with `is_embedded_in_production_cost = true` and **NO separate expense journal entry** — preventing double-counting of production loss.
   - Standalone waste (spoiled, expired, damaged, discrepancy):
     - Dr `5100 Inventory Waste & Shrinkage Loss` = `waste_cost`
     - Cr `1200 Inventory Asset` = `waste_cost`

7. **Operating Expenses, Capital Equipment & Owner Withdrawals**:
   - Operating expense: Dr `6000 Operating Expenses`, Cr `Cash/Bank`.
   - Capital equipment: Dr `1500 Equipment & Fixed Assets`, Cr `Cash/Bank` (excluded from P&L operating expenses).
   - Owner withdrawal: Dr `3100 Owner Withdrawals`, Cr `Cash/Bank` (excluded from P&L operating expenses).

8. **Account Transfers (Cash ↔ Bank ↔ Register)**:
   - Dr `Destination Cash/Bank GL`, Cr `Source Cash/Bank GL`. Zero impact on revenue or expenses.

---

## 4. Profit Formulas

- **Net Sales Revenue** = `(Retail Sales + Wholesale Sales) - Sales Returns & Credit Notes`
- **Gross Profit** = `Net Sales Revenue - Net COGS`
- **Net Operating Profit** = `Gross Profit - Operating Expenses - Standalone Inventory Waste Losses`

---

## 5. Wholesale Pricing, Payment & Immutability Rules

### 3-Tier Customer Pricing Priority
When adding a product to a wholesale invoice for Customer $C$:
1. Latest **confirmed** `customer_price_history` entry for `(C, product)` → `price_source = last_customer_price`.
2. Active `customer_product_prices` contract price for `(C, product)` → `price_source = agreed_price`.
3. `products.wholesale_price` → `price_source = default_wholesale`.
- Draft or cancelled invoices NEVER write to `customer_price_history`.
- Selling below `products.min_selling_price` or overriding price requires explicit server-side permission.

### 7 Wholesale Payment Options
Given Previous Debt $D_{\text{prev}}$ and New Invoice $I_{\text{new}}$:
1. **Credit sale**: Paid = 0 → Remaining = $D_{\text{prev}} + I_{\text{new}}$.
2. **Partial payment** ($P < I_{\text{new}}$): Applied to $I_{\text{new}}$ (unless custom selected) → Remaining = $D_{\text{prev}} + (I_{\text{new}} - P)$.
3. **Current invoice only**: Paid = $I_{\text{new}}$ → Current invoice paid; $D_{\text{prev}}$ unchanged.
4. **Current invoice + old debt**: Paid = $I_{\text{new}} + P_{\text{old}}$ → Current invoice paid; $P_{\text{old}}$ allocated to oldest unpaid/partial invoices (or selected invoices).
5. **Pay all outstanding debts**: Paid = $D_{\text{prev}} + I_{\text{new}}$ → All invoices paid; balance = 0.
6. **Custom allocation**: Authorized user explicitly assigns payment amounts across current & selected old invoices.
7. **Advance payment / Apply credit**: Excess deposit stored in `2100 Customer Advances`; available credit can be applied to future invoices.

### Invoice Immutability & Detailed Debt Rules
- Once `status = confirmed`, `sales` and `sale_items` snapshot columns cannot be edited or deleted.
- Corrections occur exclusively via `sale_returns`, `credit_notes`, or auditable `reversal` + new revision logged in `invoice_revisions`.
- **Partial Payment Attribution Rule**: Never prorate or fabricate product-level debt from an invoice-level partial payment. Display original invoice products/quantities/prices alongside invoice-level `total`, `paid_amount`, and `remaining_amount`. Only show per-product debt if explicit `payment_allocations.sale_item_id` records exist.

---

## 6. Concurrency & Idempotency Rules

1. **Idempotency Keys**: POS checkout, wholesale confirmation, purchase confirmation, and payment receipt endpoints require a unique `idempotency_key` (UUID generated per cart/form session). Duplicate submissions return the existing confirmed record rather than creating a second transaction.
2. **Pessimistic Row Locking**:
   - Lock `invoice_sequences` row (`lockForUpdate()`) when assigning sequential numbers.
   - Lock `inventory_batches` rows (`lockForUpdate()`) before checking and deducting stock.
   - Lock `customers` / `sales` (or `suppliers` / `purchases`) rows (`lockForUpdate()`) before allocating payments or checking credit limits.
3. **Post-Commit Side Effects**: Receipt printing and Reverb display broadcasts execute **after** `DB::commit()` so a printer or WebSocket error can never roll back or duplicate a confirmed sale.
