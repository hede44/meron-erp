# Architecture Decision Records (ADRs)

## ADR-001: Preserve Existing Workspace & Isolate ERP in `erp/`
- **Context**: The workspace root contains an extracted copy of the `filament/filament` monorepo.
- **Decision**: Keep all existing root files untouched and build the standalone Laravel + Filament application in `erp/`.
- **Consequences**: Zero risk of overwriting existing files; clean `composer.json`, `package.json`, `.env`, and `tests/` for the ERP.

## ADR-002: Integer IQD Money Storage & Fixed-Precision Decimal Weights
- **Context**: Iraqi Dinars (IQD) do not use fractional fils in retail/wholesale commerce, while meat weights require gram-level accuracy (`0.250` kg, `0.750` kg). Floating-point arithmetic causes penny/dinar rounding drift.
- **Decision**: Store all monetary totals, prices, payments, and ledger debits/credits as `BIGINT` integer IQD. Store weights/quantities as `DECIMAL(14, 3)` and unit costs as `DECIMAL(14, 4)`. Perform intermediate calculations with `bcmath`.
- **Consequences**: Exact financial reconciliation with zero floating-point errors; clean formatting in Western or Arabic-Indic numerals.

## ADR-003: Single Authoritative Source of Truth for Balances
- **Context**: Storing mutable `current_balance` counters on `customers`, `suppliers`, or `products` frequently drifts out of sync with ledgers.
- **Decision**:
  - **Inventory quantity**: Authoritative sum of `inventory_batches.remaining_quantity` (reconciled with `stock_movements`).
  - **Customer & Supplier balances**: Authoritative sum of `customer_ledger_entries` / `supplier_ledger_entries` (reconciled with `sales.remaining_amount` / `purchases.remaining_amount` and General Ledger accounts `1100` / `2000` / `2100`).
  - **Cash / Bank balances**: Authoritative sum of `financial_transactions` (reconciled with General Ledger `1010–1040`).
- **Consequences**: Built-in reconciliation report can prove 100% mathematical consistency across inventory, sub-ledgers, and GL.

## ADR-004: Domain Service Layer Outside Filament Resources
- **Context**: Placing complex multi-table transactional logic inside Filament Resource hooks makes business rules hard to reuse across POS, Wholesale, APIs, and automated tests.
- **Decision**: All state-mutating business operations live in dedicated stateless services under `app/Domain/*`. Filament Resources, Custom Pages, and Livewire POS components only handle UI state, authorization checks, and delegating to Domain Services.
- **Consequences**: All 26 acceptance criteria can be tested directly and reliably via Pest feature/domain tests as well as UI tests.

## ADR-005: Perpetual Weighted-Average Costing with FEFO Batch Consumption
- **Context**: Fresh and frozen meat has strict expiry dates and fluctuating bulk purchase prices.
- **Decision**: Track physical stock in `inventory_batches` with expiry dates and consume via FEFO (`expiry_date ASC`), while valuing COGS using perpetual weighted-average cost per product.
- **Consequences**: Perishable stock rotates safely (FEFO), bulk meat cost updates smoothly on every purchase, and historical COGS is permanently frozen on `sale_items`.

## ADR-006: Isolated Per-Terminal Reverb Channels for Customer Display
- **Context**: The customer-facing screen (`/customer-display/{terminal}`) sits facing customers in the shop and must never leak costs, profit margins, or restaurant debt data.
- **Decision**: Each `pos_terminals` row has a unique `uuid` and `display_token`. POS broadcasts a strictly typed `PosDisplayPayload` DTO containing only public cart/receipt fields on `pos-display.{terminal_uuid}` via local Laravel Reverb.
- **Consequences**: Works completely over local LAN without internet access; impossible for one terminal to overwrite another terminal's display or leak private data.

## ADR-007: Kurdish Sorani (`ckb`) RTL & PDF Shaping Strategy
- **Context**: DomPDF has well-known limitations with Arabic/Kurdish Sorani connected letter shaping and RTL bidi rendering (especially Sorani-specific letters `پ، چ، ژ، ڤ، گ، ڵ، ڕ، ێ، ۆ`).
- **Decision**: Use `mpdf/mpdf` (with `autoArabic` / `autoLangToFont` and Kurdish-capable Unicode fonts like `Vazirmatn` or `DejaVu Sans` / `Noto Naskh Arabic`) or headless Chrome (`Browsershot`) for A4 PDF invoices and statements, plus clean RTL HTML/CSS `@media print` templates for 80mm thermal receipts and browser A4 printing.
- **Consequences**: Crisp, properly connected Kurdish Sorani, Arabic, and English text on both thermal receipts and A4 PDFs.

## ADR-008: Local-First Shop Server Architecture
- **Context**: Power and internet interruptions occur in Erbil.
- **Decision**: Deploy the Laravel app, MySQL/MariaDB, and Laravel Reverb on a local shop server on the internal LAN (protected by UPS). All POS terminals, admin PCs, and customer displays connect over local LAN (`http://meat-erp.local` or static LAN IP) with zero external internet dependency for daily operations. Automated `spatie/laravel-backup` writes local encrypted backups on schedule and syncs off-site when internet is reachable.
- **Consequences**: Uninterrupted shop operations during internet outages, full multi-computer real-time consistency, and honest scope (no fragile unverified browser-offline queue claims).
