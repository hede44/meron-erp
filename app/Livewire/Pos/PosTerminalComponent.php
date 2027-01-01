<?php

namespace App\Livewire\Pos;

use App\Domain\Currency\ExchangeRateService;
use App\Domain\Finance\ExpenseService;
use App\Domain\Inventory\WeightBarcodeParser;
use App\Domain\Pricing\SellingPriceService;
use App\Domain\Sales\InvoiceCorrectionService;
use App\Domain\Sales\RetailPosService;
use App\Domain\Sales\SaleReturnService;
use App\Enums\PaymentOption;
use App\Events\PosDisplayUpdated;
use App\Models\Branch;
use App\Models\CashRegisterSession;
use App\Models\Category;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\HeldOrder;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturnItem;
use App\Policies\SalePolicy;
use App\Support\Money;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;

class PosTerminalComponent extends Component
{
    public ?int $terminalId = null;

    public ?int $selectedCategoryId = null;

    public string $search = '';

    public string $barcodeInput = '';

    /** @var array<int, array<string, mixed>> */
    public array $cart = [];

    public int $invoiceDiscount = 0;

    public string $invoiceDiscountType = 'fixed';

    public float $invoiceDiscountValue = 0;

    public string $customerFreeName = '';

    public string $paymentMethod = 'pos_cash';

    public string $paymentCurrency = 'IQD';

    public int $receivedCash = 0;

    public float $receivedUsd = 0;

    public ?string $activeExchangeRate = null;

    public string $idempotencyKey = '';

    public ?int $lastSaleId = null;

    public ?string $lastInvoiceNumber = null;

    public ?int $lastClosedSessionId = null;

    public bool $showShiftModal = false;

    public bool $showMyInvoicesModal = false;

    public string $myInvoicesSearch = '';

    public bool $lastPrintFailed = false;

    public ?int $editingSaleId = null;

    public ?string $editingInvoiceNumber = null;

    public string $correctionReason = '';

    public ?int $returningSaleId = null;

    public string $returnReason = '';

    /** @var array<int, array<string, mixed>> */
    public array $returnItems = [];

    public ?int $historySaleId = null;

    public int $shiftCashInput = 0;

    public bool $showPriceModal = false;

    public string $posPriceSearch = '';

    public string $posPriceReason = '';

    /** @var array<int, array{retail_price: int, wholesale_price: int}> */
    public array $posPrices = [];

    public bool $showExpenseModal = false;

    public ?int $expenseCategoryId = null;

    public string $expenseCurrency = 'IQD';

    public float $expenseAmount = 0;

    public string $expenseDescription = '';

    public ?int $expenseAccountId = null;

    public ?string $posNotice = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('access_retail_pos'), 403);

        $terminal = PosTerminal::query()->where('is_active', true)->first();
        $this->terminalId = $terminal?->id;
        $this->idempotencyKey = (string) Str::uuid();
        $latestRate = app(ExchangeRateService::class)->getLatestRate(null, false);
        $this->activeExchangeRate = $latestRate ? (string) $latestRate->rate_per_unit : null;
    }

    public function scanBarcode(WeightBarcodeParser $parser): void
    {
        $this->errorMessage = null;
        $terminal = $this->terminalId ? PosTerminal::query()->find($this->terminalId) : null;
        $parsed = $parser->parse($this->barcodeInput, $terminal);
        $this->barcodeInput = '';

        if (! $parsed) {
            $this->errorMessage = app()->getLocale() === 'ckb'
                ? 'هیچ بەرهەمێک بۆ ئەم بارکۆدە نەدۆزرایەوە.'
                : 'Product not found for scanned barcode.';

            return;
        }

        $this->addProductToCart(
            $parsed['product']->id,
            $parsed['quantity'],
            $parsed['unit_id'] ?? null,
        );
        $this->dispatch('pos-focus-barcode');
    }

    public function addProductToCart(int $productId, string $quantity = '1.000', ?int $unitIdOverride = null): void
    {
        $this->errorMessage = null;
        $product = Product::query()->with(['baseUnit', 'defaultSellingUnit', 'unitConversions'])->find($productId);

        if (! $product) {
            return;
        }

        $sellingUnit = $unitIdOverride
            ? (\App\Models\Unit::query()->find($unitIdOverride) ?? $product->defaultSellingUnit ?? $product->baseUnit)
            : ($product->defaultSellingUnit ?? $product->baseUnit);
        $unitId = $sellingUnit?->id ?? $product->base_unit_id;

        $qty = number_format((float) $quantity, 3, '.', '');
        if (bccomp($qty, '0', 3) <= 0) {
            $qty = '1.000';
        }

        foreach ($this->cart as $index => $line) {
            if ($line['product_id'] === $product->id && (int) ($line['unit_id'] ?? $unitId) === $unitId) {
                $newQty = bcadd((string) $line['quantity'], $qty, 3);
                $this->cart[$index]['quantity'] = $newQty;
                $this->cart[$index]['line_total'] = max(0, Money::multiplyToIqd($newQty, $line['unit_price']) - (int) $line['discount']);
                $this->syncCustomerDisplay();

                return;
            }
        }

        $factor = 1.0;
        if ($unitId !== $product->base_unit_id) {
            $conv = $product->unitConversions->firstWhere('from_unit_id', $unitId);
            $factor = $conv ? (float) $conv->to_base_factor : 1.0;
        }
        $isPieceConverted = $unitId !== $product->base_unit_id && (bool) ($product->baseUnit?->is_weight ?? false);

        $lineTotal = Money::multiplyToIqd($qty, $product->retail_price);

        $this->cart[] = [
            'product_id' => $product->id,
            'name' => $product->localized_name,
            'image_path' => $product->image_path,
            'unit_id' => $unitId,
            'unit' => $sellingUnit?->localized_symbol ?? ($product->baseUnit?->localized_symbol ?? ''),
            'base_unit' => $product->baseUnit?->localized_symbol ?? '',
            'is_weight' => (bool) ($sellingUnit?->is_weight ?? true),
            'is_piece_converted' => $isPieceConverted,
            'conversion_factor' => number_format($factor, 3, '.', ''),
            'quantity' => $qty,
            'unit_price' => $product->retail_price,
            'min_price' => $product->min_selling_price,
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'discount' => 0,
            'line_total' => $lineTotal,
        ];

        $this->syncCustomerDisplay();
    }

    public function updateLineConversionFactor(int $index, string $factor): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }

        $val = max(0.001, (float) $factor);
        $this->cart[$index]['conversion_factor'] = number_format($val, 3, '.', '');
        $this->syncCustomerDisplay();
    }

    public function updateQuantity(int $index, string $quantity): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }

        $qty = number_format(max(0.001, (float) $quantity), 3, '.', '');
        $this->cart[$index]['quantity'] = $qty;
        $this->recalculateCartLine($index);
        $this->syncCustomerDisplay();
    }

    public function stepQuantity(int $index, float $delta): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }

        $current = (float) $this->cart[$index]['quantity'];
        $next = max(0.001, $current + $delta);
        $this->updateQuantity($index, number_format($next, 3, '.', ''));
    }

    public function updateLinePrice(int $index, string $price): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }

        $this->errorMessage = null;
        $newPrice = max(0, (int) $price);
        $minPrice = (int) ($this->cart[$index]['min_price'] ?? 0);

        if ($minPrice > 0 && $newPrice < $minPrice && ! auth()->user()?->can('sell_below_min_price')) {
            $this->errorMessage = "Price cannot be lower than minimum permitted ({$minPrice} IQD).";

            return;
        }

        $this->cart[$index]['unit_price'] = $newPrice;
        $this->recalculateCartLine($index);
        $this->syncCustomerDisplay();
    }

    public function updateLineDiscount(int $index, string $type, string $value): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }

        $this->cart[$index]['discount_type'] = $type === 'percentage' ? 'percentage' : 'fixed';
        $this->cart[$index]['discount_value'] = max(0, (float) $value);
        $this->recalculateCartLine($index);
        $this->syncCustomerDisplay();
    }

    private function recalculateCartLine(int $index): void
    {
        $line = $this->cart[$index];
        $gross = Money::multiplyToIqd((string) $line['quantity'], (int) $line['unit_price']);
        $type = $line['discount_type'] ?? 'fixed';
        $val = (float) ($line['discount_value'] ?? 0);

        $discountIqd = $type === 'percentage'
            ? (int) round($gross * min(100, max(0, $val)) / 100)
            : min($gross, max(0, (int) $val));

        $this->cart[$index]['discount'] = $discountIqd;
        $this->cart[$index]['line_total'] = max(0, $gross - $discountIqd);
    }

    public function removeLine(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
        $this->syncCustomerDisplay();
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->customerFreeName = '';
        $this->invoiceDiscount = 0;
        $this->invoiceDiscountType = 'fixed';
        $this->invoiceDiscountValue = 0;
        $this->receivedCash = 0;
        $this->receivedUsd = 0;
        $this->editingSaleId = null;
        $this->editingInvoiceNumber = null;
        $this->correctionReason = '';
        $this->errorMessage = null;
        $this->idempotencyKey = (string) Str::uuid();
        $this->syncCustomerDisplay('idle');
    }

    public function startEditingInvoice(int $saleId): void
    {
        $this->errorMessage = null;
        $user = auth()->user();
        $sale = Sale::query()->with(['items.product.baseUnit', 'items.unit'])->findOrFail($saleId);

        try {
            app(SalePolicy::class)->assertCanCorrect($user, $sale);
        } catch (\Throwable $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->cart = $sale->items->map(static function ($item): array {
            $sellingUnitIsWeight = $item->unit?->is_weight ?? ($item->product?->baseUnit?->is_weight ?? true);
            $isPieceConverted = $item->product && $item->unit_id && $item->unit_id !== $item->product->base_unit_id && (bool) ($item->product->baseUnit?->is_weight ?? false);

            return [
                'product_id' => $item->product_id,
                'name' => $item->product_name_snapshot,
                'image_path' => $item->product?->image_path,
                'unit_id' => $item->unit_id,
                'unit' => $item->unit?->localized_symbol ?? ($item->unit_name_snapshot ?? ''),
                'base_unit' => $item->product?->baseUnit?->localized_symbol ?? '',
                'is_weight' => (bool) $sellingUnitIsWeight,
                'is_piece_converted' => $isPieceConverted,
                'conversion_factor' => number_format((float) ($item->conversion_factor ?: 1), 3, '.', ''),
                'quantity' => number_format((float) $item->quantity, 3, '.', ''),
                'unit_price' => (int) $item->unit_price,
                'min_price' => (int) ($item->product?->min_selling_price ?? 0),
                'discount_type' => $item->discount_type ?? 'fixed',
                'discount_value' => (float) ($item->discount_value ?: $item->discount_amount),
                'discount' => (int) $item->discount_amount,
                'line_total' => (int) $item->line_total,
            ];
        })->all();

        $this->customerFreeName = (string) ($sale->customer_free_name ?? '');
        $this->invoiceDiscountType = (string) ($sale->invoice_discount_type ?? 'fixed');
        $this->invoiceDiscountValue = (float) ($sale->invoice_discount_value ?: $sale->invoice_discount_amount);
        $this->invoiceDiscount = (int) $sale->invoice_discount_amount;
        $this->paymentMethod = $sale->payment_option?->value ?? 'pos_cash';
        $this->paymentCurrency = (string) ($sale->payment_currency ?? 'IQD');
        $this->receivedCash = (int) $sale->received_cash;
        $this->receivedUsd = (float) $sale->received_usd_amount;
        $this->editingSaleId = $sale->id;
        $this->editingInvoiceNumber = $sale->invoice_number;
        $this->correctionReason = '';
        $this->showMyInvoicesModal = false;
        $this->idempotencyKey = (string) Str::uuid();
        $this->syncCustomerDisplay();
    }

    public function cancelEditingInvoice(): void
    {
        $this->clearCart();
    }

    public function openReturnModal(int $saleId): void
    {
        $this->errorMessage = null;
        if (! (auth()->user()?->can('create_sale_return') ?? false)) {
            $this->errorMessage = __('erp.errors.invoice_edit_unauthorized');

            return;
        }

        $sale = Sale::query()->with('items.product.baseUnit')->findOrFail($saleId);
        $this->returningSaleId = $sale->id;
        $this->returnReason = '';
        $this->returnItems = $sale->items->map(static function ($item): array {
            $alreadyReturned = (float) SaleReturnItem::query()
                ->where('sale_item_id', $item->id)
                ->sum('base_quantity');
            $remaining = max(0, (float) $item->base_quantity - $alreadyReturned);

            return [
                'sale_item_id' => $item->id,
                'name' => $item->product_name_snapshot,
                'unit' => $item->product?->baseUnit?->localized_symbol ?? ($item->unit_name_snapshot ?? ''),
                'max_quantity' => number_format($remaining, 3, '.', ''),
                'quantity' => $remaining > 0 ? number_format($remaining, 3, '.', '') : '0.000',
                'selected' => $remaining > 0,
                'is_resellable' => true,
            ];
        })->all();
    }

    public function submitPosReturn(SaleReturnService $returnService): void
    {
        $this->errorMessage = null;
        if (! $this->returningSaleId || ! (auth()->user()?->can('create_sale_return') ?? false)) {
            return;
        }

        try {
            $sale = Sale::query()->findOrFail($this->returningSaleId);
            $selectedLines = [];
            foreach ($this->returnItems as $row) {
                if (! ($row['selected'] ?? false)) {
                    continue;
                }
                $qty = number_format((float) ($row['quantity'] ?? 0), 3, '.', '');
                if (bccomp($qty, '0', 3) <= 0) {
                    continue;
                }
                $selectedLines[] = [
                    'sale_item_id' => (int) $row['sale_item_id'],
                    'base_quantity' => $qty,
                    'is_resellable' => (bool) ($row['is_resellable'] ?? false),
                ];
            }

            if (empty($selectedLines)) {
                $this->errorMessage = app()->getLocale() === 'ckb'
                    ? 'تکایە لانیکەم کاڵایەک بۆ گەڕاندنەوە دیاری بکە.'
                    : 'Select at least one item to return.';

                return;
            }

            $terminal = $this->terminalId ? PosTerminal::query()->with('cashRegister')->find($this->terminalId) : null;
            $accountId = $terminal?->cashRegister?->financial_account_id
                ?? FinancialAccount::query()->where('code', 'POS-CASH-1')->value('id')
                ?? FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id');

            $ret = $returnService->confirmReturn(
                sale: $sale,
                items: $selectedLines,
                refundMethod: $sale->customer_id ? 'customer_credit' : 'cash_refund',
                financialAccountId: $accountId,
                reason: trim($this->returnReason) !== '' ? trim($this->returnReason) : 'POS Return',
                userId: auth()->id(),
            );

            $this->returningSaleId = null;
            $this->returnItems = [];
            $this->returnReason = '';
            $this->lastInvoiceNumber = $ret->return_number;
        } catch (\Throwable $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function openHistoryModal(int $saleId): void
    {
        $this->historySaleId = $saleId;
    }

    public function holdOrder(): void
    {
        if (empty($this->cart)) {
            return;
        }

        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        HeldOrder::query()->create([
            'branch_id' => $branchId,
            'pos_terminal_id' => $this->terminalId,
            'reference_label' => ($this->customerFreeName !== '' ? $this->customerFreeName.' - ' : '').'HOLD-'.now()->format('His'),
            'cart_payload' => [
                'cart' => $this->cart,
                'customer_free_name' => $this->customerFreeName,
                'invoice_discount' => $this->invoiceDiscount,
                'invoice_discount_type' => $this->invoiceDiscountType,
                'invoice_discount_value' => $this->invoiceDiscountValue,
            ],
            'held_by' => auth()->id(),
            'expires_at' => now()->addHours(12),
        ]);

        $this->clearCart();
    }

    public function resumeOrder(int $heldOrderId): void
    {
        $held = HeldOrder::query()->find($heldOrderId);
        if (! $held) {
            return;
        }

        $this->cart = $held->cart_payload['cart'] ?? [];
        $this->customerFreeName = (string) ($held->cart_payload['customer_free_name'] ?? '');
        $this->invoiceDiscount = (int) ($held->cart_payload['invoice_discount'] ?? 0);
        $this->invoiceDiscountType = (string) ($held->cart_payload['invoice_discount_type'] ?? 'fixed');
        $this->invoiceDiscountValue = (float) ($held->cart_payload['invoice_discount_value'] ?? 0);
        $held->delete();
        $this->syncCustomerDisplay();
    }

    public function checkout(RetailPosService $posService, InvoiceCorrectionService $correctionService): void
    {
        $this->errorMessage = null;

        if (empty($this->cart)) {
            $this->errorMessage = app()->getLocale() === 'ckb' ? 'سەبەتە بەتاڵە.' : 'Cart is empty.';

            return;
        }

        if ($this->editingSaleId !== null && trim($this->correctionReason) === '') {
            $this->errorMessage = app()->getLocale() === 'ckb'
                ? 'تکایە هۆکاری دەستکاریکردن بنووسە.'
                : 'Please enter a reason for editing this invoice.';

            return;
        }

        try {
            $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');
            $terminal = $this->terminalId ? PosTerminal::query()->find($this->terminalId) : null;
            $openSession = $terminal?->cash_register_id
                ? CashRegisterSession::query()->where('cash_register_id', $terminal->cash_register_id)->where('status', 'open')->first()
                : null;

            $total = $this->getCartTotalProperty();
            $received = ($this->receivedCash > 0 || $this->receivedUsd > 0) ? $this->receivedCash : $total;

            $payload = [
                'branch_id' => $branchId,
                'pos_terminal_id' => $terminal?->id,
                'cash_register_session_id' => $openSession?->id,
                'customer_free_name' => trim($this->customerFreeName) !== '' ? trim($this->customerFreeName) : null,
                'payment_option' => PaymentOption::from($this->paymentMethod)->value,
                'payment_currency' => $this->paymentCurrency,
                'received_cash' => $received,
                'received_usd_amount' => $this->receivedUsd,
                'invoice_discount_type' => $this->invoiceDiscountType,
                'invoice_discount_value' => $this->invoiceDiscountValue ?: $this->invoiceDiscount,
                'invoice_discount' => $this->getComputedInvoiceDiscountProperty(),
                'idempotency_key' => $this->idempotencyKey,
                'items' => array_map(static fn (array $line): array => [
                    'product_id' => $line['product_id'],
                    'unit_id' => $line['unit_id'],
                    'custom_conversion_factor' => ($line['is_piece_converted'] ?? false) ? ($line['conversion_factor'] ?? null) : null,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount_type' => $line['discount_type'] ?? 'fixed',
                    'discount_value' => $line['discount_value'] ?? ($line['discount'] ?? 0),
                    'discount_amount' => $line['discount'] ?? 0,
                ], $this->cart),
            ];

            if ($this->editingSaleId !== null) {
                $originalSale = Sale::query()->findOrFail($this->editingSaleId);
                $sale = $correctionService->correctSale(
                    $originalSale,
                    $payload,
                    trim($this->correctionReason),
                    auth()->user(),
                );
            } else {
                $sale = $posService->checkout($payload);
            }

            $this->lastSaleId = $sale->id;
            $this->lastInvoiceNumber = $sale->invoice_number;
            $this->lastPrintFailed = false;
            $this->cart = [];
            $this->customerFreeName = '';
            $this->invoiceDiscount = 0;
            $this->invoiceDiscountType = 'fixed';
            $this->invoiceDiscountValue = 0;
            $this->receivedCash = 0;
            $this->receivedUsd = 0;
            $this->editingSaleId = null;
            $this->editingInvoiceNumber = null;
            $this->correctionReason = '';
            $this->idempotencyKey = (string) Str::uuid();

            $sale->forceFill([
                'print_attempts' => $sale->print_attempts + 1,
                'last_printed_at' => now(),
            ])->save();

            $this->dispatch('pos-auto-print', [
                'saleId' => $sale->id,
                'url' => route('erp.receipt.print', ['sale' => $sale->id, 'auto' => 1]),
                'auto' => (bool) ($terminal?->auto_print_receipt ?? true),
                'bridgeUrl' => $terminal?->silent_print_bridge_url,
                'printerName' => $terminal?->default_printer_name,
            ]);
        } catch (\Throwable $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function retryPrint(): void
    {
        if (! $this->lastSaleId) {
            return;
        }

        $sale = Sale::query()->find($this->lastSaleId);
        if (! $sale) {
            return;
        }

        $sale->forceFill([
            'print_attempts' => $sale->print_attempts + 1,
            'last_printed_at' => now(),
        ])->save();

        $this->lastPrintFailed = false;
        $terminal = $this->terminalId ? PosTerminal::query()->find($this->terminalId) : null;

        $this->dispatch('pos-auto-print', [
            'saleId' => $sale->id,
            'url' => route('erp.receipt.print', ['sale' => $sale->id, 'auto' => 1]),
            'auto' => true,
            'bridgeUrl' => $terminal?->silent_print_bridge_url,
            'printerName' => $terminal?->default_printer_name,
        ]);
    }

    public function markPrintStatus(int $saleId, bool $success): void
    {
        $this->lastPrintFailed = ! $success;
    }

    public function getCartSubtotalProperty(): int
    {
        return array_sum(array_column($this->cart, 'line_total'));
    }

    public function getComputedInvoiceDiscountProperty(): int
    {
        $sub = $this->cartSubtotal;
        if ($this->invoiceDiscountType === 'percentage') {
            $pct = min(100, max(0, (float) $this->invoiceDiscountValue));

            return (int) round($sub * $pct / 100);
        }

        $val = $this->invoiceDiscountValue > 0 ? (int) $this->invoiceDiscountValue : $this->invoiceDiscount;

        return min($sub, max(0, $val));
    }

    public function getCartTotalProperty(): int
    {
        return max(0, $this->cartSubtotal - $this->computedInvoiceDiscount);
    }

    public function getCartTotalUsdProperty(): ?string
    {
        if (! $this->activeExchangeRate || bccomp($this->activeExchangeRate, '0', 4) <= 0) {
            return null;
        }

        return bcdiv((string) $this->cartTotal, $this->activeExchangeRate, 2);
    }

    public function getChangeAmountProperty(): int
    {
        $usdEq = 0;
        if ($this->receivedUsd > 0 && $this->activeExchangeRate) {
            $usdEq = Money::multiplyToIqd(number_format($this->receivedUsd, 2, '.', ''), $this->activeExchangeRate);
        }

        return max(0, ($this->receivedCash + $usdEq) - $this->cartTotal);
    }

    private function syncCustomerDisplay(string $state = 'active'): void
    {
        if (! $this->terminalId) {
            return;
        }

        $terminal = PosTerminal::query()->find($this->terminalId);
        if (! $terminal) {
            return;
        }

        PosDisplayUpdated::broadcastForTerminal($terminal, [
            'state' => empty($this->cart) ? 'idle' : $state,
            'items' => $this->cart,
            'subtotal' => $this->cartSubtotal,
            'discount' => $this->invoiceDiscount,
            'total' => $this->cartTotal,
            'received' => $this->receivedCash,
            'change' => $this->changeAmount,
        ]);
    }

    public function render(): View
    {
        $branchId = auth()->user()?->branch_id ?? Branch::query()->where('is_default', true)->value('id');
        $categories = Category::query()
            ->where('is_active', true)
            ->whereHas('products', fn ($q) => $q->where('is_active', true))
            ->withCount(['products' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')
            ->get();

        $totalProductsCount = Product::query()->where('is_active', true)->count();

        $productsQuery = Product::query()
            ->with(['baseUnit', 'defaultSellingUnit', 'unitConversions', 'category', 'meatStockPool', 'inventoryBatches'])
            ->where('is_active', true);

        if ($this->selectedCategoryId) {
            $productsQuery->where('category_id', $this->selectedCategoryId);
        }

        if (trim($this->search) !== '') {
            $term = trim($this->search);
            $productsQuery->where(function ($query) use ($term): void {
                $query->where('name_ckb', 'like', "%{$term}%")
                    ->orWhere('name_en', 'like', "%{$term}%")
                    ->orWhere('sku', 'like', "%{$term}%")
                    ->orWhere('primary_barcode', 'like', "%{$term}%")
                    ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', 'like', "%{$term}%")->orWhere('scale_plu_code', 'like', "%{$term}%"));
            });
        }

        $products = $productsQuery->orderBy('id')->limit(48)->get();

        $poolIds = $products->pluck('meat_stock_pool_id')->filter()->unique()->values();
        $individualIds = $products
            ->filter(static fn (Product $product): bool => ! $product->usesSharedPool())
            ->pluck('id')
            ->values();

        $poolStockMap = $poolIds->isEmpty()
            ? collect()
            : \App\Models\InventoryBatch::query()
                ->whereIn('meat_stock_pool_id', $poolIds)
                ->where('status', 'active')
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->groupBy('meat_stock_pool_id')
                ->selectRaw('meat_stock_pool_id, SUM(remaining_quantity) as total_qty')
                ->pluck('total_qty', 'meat_stock_pool_id');

        $individualStockMap = $individualIds->isEmpty()
            ? collect()
            : \App\Models\InventoryBatch::query()
                ->whereIn('product_id', $individualIds)
                ->where('status', 'active')
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(remaining_quantity) as total_qty')
                ->pluck('total_qty', 'product_id');

        $products = $products->map(static function (Product $product) use ($poolStockMap, $individualStockMap): Product {
            $rawQty = $product->usesSharedPool()
                ? (float) ($poolStockMap[$product->meat_stock_pool_id] ?? 0)
                : (float) ($individualStockMap[$product->id] ?? 0);

            $product->setAttribute('live_stock', number_format($rawQty, 3, '.', ''));

            return $product;
        });

        $heldOrders = HeldOrder::query()
            ->when($this->terminalId, fn ($q) => $q->where('pos_terminal_id', $this->terminalId))
            ->latest()
            ->limit(10)
            ->get();

        $terminal = $this->terminalId ? PosTerminal::query()->with('cashRegister')->find($this->terminalId) : null;
        $openSession = $terminal?->cash_register_id
            ? CashRegisterSession::query()->where('cash_register_id', $terminal->cash_register_id)->where('status', 'open')->first()
            : null;
        $liveRate = app(\App\Domain\Currency\ExchangeRateService::class)->getLatestRate(null, ! app()->runningUnitTests());

        $myInvoices = $this->showMyInvoicesModal
            ? Sale::query()
                ->with(['revisions.creator', 'returns', 'correctionOf', 'correctedBy'])
                ->where('created_by', auth()->id())
                ->when(trim($this->myInvoicesSearch) !== '', fn ($q) => $q->where(function ($sub): void {
                    $needle = '%'.trim($this->myInvoicesSearch).'%';
                    $sub->where('invoice_number', 'like', $needle)
                        ->orWhere('customer_free_name', 'like', $needle)
                        ->orWhere('customer_name_snapshot', 'like', $needle);
                }))
                ->orderByDesc('id')
                ->limit(25)
                ->get()
            : collect();

        $historySale = $this->historySaleId
            ? Sale::query()->with(['revisions.creator', 'returns.items', 'creditNotes', 'correctionOf', 'correctedBy'])->find($this->historySaleId)
            : null;

        $salePolicy = app(SalePolicy::class);
        $user = auth()->user();

        $priceProducts = $this->showPriceModal
            ? Product::query()
                ->with(['baseUnit', 'defaultSellingUnit'])
                ->where('is_active', true)
                ->when(trim($this->posPriceSearch) !== '', fn ($q) => $q->where(function ($sub): void {
                    $needle = '%'.trim($this->posPriceSearch).'%';
                    $sub->where('name_ckb', 'like', $needle)
                        ->orWhere('name_en', 'like', $needle)
                        ->orWhere('sku', 'like', $needle);
                }))
                ->orderBy('id')
                ->limit(40)
                ->get()
            : collect();

        $expenseCategories = $this->showExpenseModal
            ? ExpenseCategory::query()->where('is_active', true)->orderBy('id')->get()
            : collect();

        $expenseAccounts = $this->showExpenseModal
            ? FinancialAccount::query()
                ->where('is_active', true)
                ->when($this->expenseCurrency === 'USD', fn ($q) => $q->where('currency_code', 'USD'), fn ($q) => $q->where('currency_code', 'IQD'))
                ->orderBy('id')
                ->get()
            : collect();

        $recentPosExpenses = $this->showExpenseModal
            ? Expense::query()
                ->with('category')
                ->where('created_by', auth()->id())
                ->whereDate('expense_date', now()->toDateString())
                ->orderByDesc('id')
                ->limit(15)
                ->get()
            : collect();

        $shiftSummary = ($this->showShiftModal && $openSession)
            ? app(\App\Domain\Finance\CashRegisterService::class)->shiftSummary($openSession)
            : null;

        return view('livewire.pos.terminal', [
            'categories' => $categories,
            'totalProductsCount' => $totalProductsCount,
            'products' => $products,
            'heldOrders' => $heldOrders,
            'terminal' => $terminal,
            'openSession' => $openSession,
            'shiftSummary' => $shiftSummary,
            'liveRate' => $liveRate,
            'myInvoices' => $myInvoices,
            'historySale' => $historySale,
            'salePolicy' => $salePolicy,
            'currentUser' => $user,
            'priceProducts' => $priceProducts,
            'expenseCategories' => $expenseCategories,
            'expenseAccounts' => $expenseAccounts,
            'recentPosExpenses' => $recentPosExpenses,
        ])->layout('layouts.pos');
    }

    public function openPriceModal(): void
    {
        $this->errorMessage = null;
        $this->posNotice = null;
        if (! (auth()->user()?->can('manage_selling_prices') ?? false)) {
            return;
        }

        $this->posPrices = [];
        foreach (Product::query()->where('is_active', true)->orderBy('id')->get() as $product) {
            $this->posPrices[$product->id] = [
                'retail_price' => (int) $product->retail_price,
                'wholesale_price' => (int) $product->wholesale_price,
            ];
        }

        $this->posPriceReason = '';
        $this->showPriceModal = true;
    }

    public function savePosPrices(SellingPriceService $service): void
    {
        $this->errorMessage = null;
        if (! (auth()->user()?->can('manage_selling_prices') ?? false)) {
            return;
        }

        try {
            $canSeeWholesale = auth()->user()?->can('view_dashboard') ?? false;
            $updates = [];
            foreach ($this->posPrices as $productId => $row) {
                $item = [
                    'product_id' => (int) $productId,
                    'retail_price' => (int) ($row['retail_price'] ?? 0),
                    'reason' => trim($this->posPriceReason) !== '' ? trim($this->posPriceReason) : 'POS price update',
                ];

                if ($canSeeWholesale && isset($row['wholesale_price'])) {
                    $item['wholesale_price'] = (int) $row['wholesale_price'];
                }

                $updates[] = $item;
            }

            $changed = $service->updatePrices($updates, auth()->id());
            $this->showPriceModal = false;
            $this->posNotice = app()->getLocale() === 'ckb'
                ? "نرخەکان بە سەرکەوتوویی نوێکرانەوە ({$changed})"
                : "Selling prices updated ({$changed}).";
        } catch (\Throwable $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function openExpenseModal(): void
    {
        $this->errorMessage = null;
        $this->posNotice = null;
        if (! (auth()->user()?->can('manage_expenses') ?? false)) {
            return;
        }

        $terminal = $this->terminalId ? PosTerminal::query()->with('cashRegister')->find($this->terminalId) : null;
        $this->expenseCategoryId = ExpenseCategory::query()->where('is_active', true)->orderBy('id')->value('id');
        $this->expenseCurrency = 'IQD';
        $this->expenseAmount = 0;
        $this->expenseDescription = '';
        $this->expenseAccountId = $terminal?->cashRegister?->financial_account_id
            ?? FinancialAccount::query()->where('code', 'POS-CASH-1')->value('id')
            ?? FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id');
        $this->showExpenseModal = true;
    }

    public function updatedExpenseCurrency(string $value): void
    {
        $targetCode = strtoupper($value) === 'USD' ? 'USD-CASH' : 'POS-CASH-1';
        $accountId = FinancialAccount::query()->where('code', $targetCode)->value('id')
            ?? FinancialAccount::query()->where('currency_code', strtoupper($value))->where('is_active', true)->value('id');

        if ($accountId) {
            $this->expenseAccountId = $accountId;
        }
    }

    public function submitPosExpense(ExpenseService $expenseService): void
    {
        $this->errorMessage = null;
        if (! (auth()->user()?->can('manage_expenses') ?? false)) {
            return;
        }

        try {
            $branchId = auth()->user()?->branch_id ?? Branch::query()->where('is_default', true)->value('id') ?? 1;
            $terminal = $this->terminalId ? PosTerminal::query()->find($this->terminalId) : null;
            $openSession = $terminal?->cash_register_id
                ? CashRegisterSession::query()->where('cash_register_id', $terminal->cash_register_id)->where('status', 'open')->first()
                : null;

            $currency = strtoupper($this->expenseCurrency) === 'USD' ? 'USD' : 'IQD';
            $expense = $expenseService->recordExpense([
                'branch_id' => $branchId,
                'expense_category_id' => (int) $this->expenseCategoryId,
                'description' => trim($this->expenseDescription) !== '' ? trim($this->expenseDescription) : 'خەرجی POS',
                'currency_code' => $currency,
                'amount' => $currency === 'IQD' ? (int) round($this->expenseAmount) : null,
                'original_amount' => $currency === 'USD' ? $this->expenseAmount : null,
                'financial_account_id' => (int) $this->expenseAccountId,
                'cash_register_session_id' => $openSession?->id,
                'user_id' => auth()->id(),
            ]);

            $this->showExpenseModal = false;
            $this->expenseAmount = 0;
            $this->expenseDescription = '';
            $this->posNotice = "{$expense->expense_number} — ".Money::format($expense->amount);
        } catch (\Throwable $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function openShiftModal(\App\Domain\Finance\CashRegisterService $registerService): void
    {
        $this->errorMessage = null;
        $this->posNotice = null;
        if (! (auth()->user()?->can('open_close_cash_register') ?? false)) {
            return;
        }

        $terminal = $this->terminalId ? PosTerminal::query()->find($this->terminalId) : null;
        $openSession = $terminal?->cash_register_id
            ? CashRegisterSession::query()->where('cash_register_id', $terminal->cash_register_id)->where('status', 'open')->first()
            : null;

        $this->shiftCashInput = $openSession ? $registerService->expectedCashBalance($openSession) : 0;
        $this->showShiftModal = true;
    }

    public function openShift(\App\Domain\Finance\CashRegisterService $registerService): void
    {
        $this->errorMessage = null;
        if (! (auth()->user()?->can('open_close_cash_register') ?? false)) {
            return;
        }

        $terminal = $this->terminalId ? PosTerminal::query()->with('cashRegister')->find($this->terminalId) : null;

        if (! $terminal?->cashRegister) {
            $this->errorMessage = 'No cash register assigned to this POS terminal.';

            return;
        }

        try {
            $registerService->openSession($terminal->cashRegister, max(0, $this->shiftCashInput), auth()->id());
            $this->shiftCashInput = 0;
            $this->showShiftModal = false;
            $this->posNotice = app()->getLocale() === 'ckb'
                ? 'سندوق بە سەرکەوتوویی کرایەوە.'
                : 'Cash register shift opened.';
        } catch (\Throwable $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function closeShift(\App\Domain\Finance\CashRegisterService $registerService): void
    {
        $this->errorMessage = null;
        if (! (auth()->user()?->can('open_close_cash_register') ?? false)) {
            return;
        }

        $terminal = $this->terminalId ? PosTerminal::query()->find($this->terminalId) : null;
        $openSession = $terminal?->cash_register_id
            ? CashRegisterSession::query()->where('cash_register_id', $terminal->cash_register_id)->where('status', 'open')->first()
            : null;

        if (! $openSession) {
            $this->errorMessage = 'No open shift to close.';

            return;
        }

        try {
            $closed = $registerService->closeSession($openSession, max(0, $this->shiftCashInput));
            $this->lastClosedSessionId = $closed->id;
            $this->shiftCashInput = 0;
            $this->showShiftModal = false;
            $this->posNotice = app()->getLocale() === 'ckb'
                ? 'سندوق داخرا — پسووڵەی کۆتایی ڕۆژ ئامادەیە.'
                : 'Shift closed — End-of-Day receipt ready.';

            $this->dispatch('pos-auto-print', [
                'saleId' => null,
                'url' => route('erp.shift.receipt', ['session' => $closed->id, 'auto' => 1]),
                'auto' => (bool) ($terminal?->auto_print_receipt ?? true),
                'bridgeUrl' => $terminal?->silent_print_bridge_url,
                'printerName' => $terminal?->default_printer_name,
            ]);
        } catch (\Throwable $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }
}
