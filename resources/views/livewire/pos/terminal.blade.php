<div
    class="min-h-screen lg:h-screen flex flex-col lg:overflow-hidden bg-[#F6F6F8] text-zinc-900"
    x-data="{
        showDiscountBox: false,
        triggerAutoPrint(detail) {
            if (!detail || !detail.auto) return;
            if (detail.bridgeUrl) {
                fetch(detail.bridgeUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ url: detail.url, printer: detail.printerName })
                }).then((res) => {
                    $wire.markPrintStatus(detail.saleId, res.ok);
                }).catch(() => {
                    $wire.markPrintStatus(detail.saleId, false);
                });
                return;
            }
            const frame = document.getElementById('pos-print-frame');
            if (frame) {
                frame.onload = () => {
                    setTimeout(() => {
                        try {
                            frame.contentWindow.focus();
                            frame.contentWindow.print();
                            $wire.markPrintStatus(detail.saleId, true);
                        } catch (error) {
                            $wire.markPrintStatus(detail.saleId, false);
                        }
                    }, 250);
                };
                frame.src = detail.url + '&iframe=1&t=' + Date.now();
            } else {
                window.open(detail.url, '_blank');
            }
        }
    }"
    @pos-auto-print.window="triggerAutoPrint($event.detail[0] ?? $event.detail)"
    @pos-focus-barcode.window="$nextTick(() => $refs.barcodeInput?.focus())"
    @keydown.window.f2.prevent="$refs.barcodeInput.focus()"
    @keydown.window.f4.prevent="$wire.checkout()"
    @keydown.window.f8.prevent="$wire.holdOrder()"
    @keydown.window.escape.prevent="$wire.clearCart()"
>
    <iframe id="pos-print-frame" style="position:fixed;right:0;bottom:0;width:0;height:0;border:0;opacity:0;pointer-events:none;" title="POS Receipt Print Frame"></iframe>

    {{-- Top Navigation Header (Clean MERON Red Branding, Non-Cramped) --}}
    <header class="bg-white border-b border-zinc-200 px-5 py-3 flex flex-wrap items-center justify-between gap-3 shrink-0">
        <div class="flex items-center gap-3">
            @if ($currentUser?->can('view_dashboard'))
                <a
                    href="/admin"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-700 text-xs font-bold transition"
                >
                    ← {{ __('erp.actions.return_to_dashboard') }}
                </a>
            @else
                <form method="POST" action="{{ route('filament.admin.auth.logout') }}" class="inline">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-zinc-100 hover:bg-rose-50 hover:text-rose-700 text-zinc-700 text-xs font-bold transition"
                    >
                        🚪 {{ __('erp.pos.logout') }}
                    </button>
                </form>
            @endif
            <div class="flex items-center gap-2.5">
                <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" class="h-9 w-auto object-contain" />
                <h1 class="text-lg font-extrabold tracking-tight text-zinc-900">
                    {{ __('erp.nav_items.retail_pos') }}
                </h1>
            </div>
            @if ($terminal)
                <span class="hidden md:inline-flex items-center px-3 py-1 rounded-full bg-zinc-100 text-zinc-600 text-xs font-semibold">
                    {{ $terminal->name }} · {{ auth()->user()?->name }}
                </span>
            @endif
            @if ($liveRate)
                <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#A31621]/10 text-[#A31621] text-xs font-bold">
                    100$ = {{ number_format($liveRate->quoted_value) }} د.ع
                </span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="$set('showMyInvoicesModal', true)"
                class="px-3.5 py-2 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-800 text-xs font-bold transition"
            >
                🧾 {{ __('erp.pos.my_invoices') }}
            </button>

            @if ($currentUser?->can('create_sale_return'))
                <button
                    type="button"
                    wire:click="$set('showMyInvoicesModal', true)"
                    class="px-3.5 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 text-xs font-bold transition"
                >
                    ↩ گەڕانەوەی پسووڵە
                </button>
            @endif

            @if ($terminal)
                <a
                    href="{{ route('erp.customer-display', ['terminal' => $terminal->uuid]) }}"
                    target="_blank"
                    class="px-3.5 py-2 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-800 text-xs font-bold transition"
                >
                    شاشەی کڕیار ↗
                </a>
            @endif

            @if ($currentUser?->can('manage_selling_prices'))
                <button
                    type="button"
                    wire:click="openPriceModal"
                    class="px-3.5 py-2 rounded-xl bg-[#A31621]/10 hover:bg-[#A31621]/20 text-[#A31621] text-xs font-bold transition"
                >
                    🏷 {{ __('erp.quick_actions.price_management') }}
                </button>
            @endif

            @if ($currentUser?->can('manage_expenses'))
                <button
                    type="button"
                    wire:click="openExpenseModal"
                    class="px-3.5 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-800 text-xs font-bold transition"
                >
                    💸 {{ __('erp.quick_actions.expenses') }}
                </button>
            @endif

            <button
                type="button"
                @click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()"
                class="px-3 py-2 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-700 text-xs font-semibold transition"
            >
                {{ __('erp.actions.fullscreen') }}
            </button>

            @if ($currentUser?->can('open_close_cash_register'))
                <button
                    type="button"
                    wire:click="openShiftModal"
                    class="px-4 py-2 rounded-xl text-xs font-bold text-white transition shadow-sm {{ $openSession ? 'bg-amber-600 hover:bg-amber-700' : 'bg-[#A31621] hover:bg-[#89111b]' }}"
                >
                    {{ $openSession ? 'داخستنی سندوق (کۆتایی ڕۆژ)' : 'کردنەوەی سندوق' }}
                </button>
            @endif

            @if ($lastClosedSessionId)
                <a
                    href="{{ route('erp.shift.receipt', ['session' => $lastClosedSessionId]) }}"
                    target="_blank"
                    class="px-3.5 py-2 rounded-xl bg-zinc-900 hover:bg-zinc-800 text-white text-xs font-bold"
                >
                    🖨 پسووڵەی کۆتایی ڕۆژ
                </a>
            @endif
        </div>
    </header>

    {{-- Main Workspace: Product Catalog (Start) + Detail Transaction Cart (End) --}}
    <div class="flex-1 grid grid-cols-12 gap-4 p-3 sm:p-4 lg:overflow-hidden">
        {{-- Catalog Panel --}}
        <section class="col-span-12 lg:col-span-7 xl:col-span-8 flex flex-col lg:overflow-hidden gap-3">
            @if ($posNotice)
                <div class="px-4 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold flex items-center justify-between gap-2 shrink-0">
                    <span>✓ {{ $posNotice }}</span>
                    <button type="button" wire:click="$set('posNotice', null)" class="text-emerald-700 hover:text-emerald-950 font-bold">✕</button>
                </div>
            @endif

            {{-- Barcode + Search Bar Row --}}
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 shrink-0">
                <form wire:submit="scanBarcode" class="md:col-span-6 flex gap-2 bg-white p-1.5 rounded-2xl border border-zinc-200 shadow-sm">
                    <input
                        x-ref="barcodeInput"
                        wire:model="barcodeInput"
                        type="text"
                        autofocus
                        placeholder="بارکۆد یان کۆدی تەرازوو لێبدە (F2)..."
                        class="flex-1 bg-transparent px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none"
                    />
                    <button
                        type="submit"
                        class="px-5 py-2 rounded-xl bg-[#A31621] hover:bg-[#89111b] text-white text-xs font-bold transition"
                    >
                        زیادکردن
                    </button>
                </form>

                <div class="md:col-span-6 bg-white p-1.5 rounded-2xl border border-zinc-200 shadow-sm flex items-center">
                    <span class="px-3 text-zinc-400 text-sm">🔍</span>
                    <input
                        wire:model.live.debounce.200ms="search"
                        type="text"
                        placeholder="گەڕان بە ناوی گۆشت، بەرهەم یان کۆد..."
                        class="w-full bg-transparent py-2 pe-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none"
                    />
                </div>
            </div>

            {{-- Category Filter Pills with Item Counts --}}
            <div class="flex gap-2 overflow-x-auto pb-1 shrink-0">
                <button
                    type="button"
                    wire:click="$set('selectedCategoryId', null)"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-bold whitespace-nowrap transition border {{ $selectedCategoryId === null ? 'bg-[#A31621] text-white border-[#A31621] shadow-sm' : 'bg-white text-zinc-700 border-zinc-200 hover:border-[#A31621]/40' }}"
                >
                    <span>هەمووی</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] {{ $selectedCategoryId === null ? 'bg-white/20 text-white' : 'bg-zinc-100 text-zinc-600' }}">
                        {{ $totalProductsCount }}
                    </span>
                </button>
                @foreach ($categories as $category)
                    @if ($category->products_count > 0)
                        <button
                            type="button"
                            wire:click="$set('selectedCategoryId', {{ $category->id }})"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-bold whitespace-nowrap transition border {{ $selectedCategoryId === $category->id ? 'bg-[#A31621] text-white border-[#A31621] shadow-sm' : 'bg-white text-zinc-700 border-zinc-200 hover:border-[#A31621]/40' }}"
                        >
                            <span>{{ $category->localized_name }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] {{ $selectedCategoryId === $category->id ? 'bg-white/20 text-white' : 'bg-zinc-100 text-zinc-600' }}">
                                {{ $category->products_count }}
                            </span>
                        </button>
                    @endif
                @endforeach
            </div>

            {{-- Product Cards Grid --}}
            <div class="flex-1 overflow-y-auto pe-1">
                <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3 content-start">
                    @foreach ($products as $product)
                        @php
                            $stock = (string) ($product->getAttribute('live_stock') ?? '0.000');
                            $isOut = (float) $stock <= 0 && $product->track_inventory;
                            $isLow = (float) $stock <= (float) $product->min_stock_level && $product->track_inventory;
                            $baseUnitSymbol = $product->baseUnit?->localized_symbol ?? '';
                            $sellingUnitSymbol = $product->defaultSellingUnit?->localized_symbol ?? $baseUnitSymbol;
                            $pieceConversion = ($product->default_selling_unit_id && $product->default_selling_unit_id !== $product->base_unit_id)
                                ? $product->unitConversions->firstWhere('from_unit_id', $product->default_selling_unit_id)
                                : null;
                        @endphp
                        <div class="bg-white rounded-2xl border border-zinc-200/90 hover:border-[#A31621]/50 hover:shadow-md transition p-3 flex flex-col justify-between gap-2.5">
                            {{-- Top Visual Thumbnail / Stock Pill --}}
                            <div class="relative rounded-xl bg-zinc-100 h-28 flex items-center justify-center overflow-hidden">
                                @if ($product->image_url)
                                    <img src="{{ $product->image_url }}" alt="{{ $product->localized_name }}" class="w-full h-full object-cover" />
                                @else
                                    <div class="flex flex-col items-center justify-center text-center px-2">
                                        <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" class="h-14 w-auto object-contain opacity-85" />
                                        <span class="text-[11px] text-zinc-500 mt-1">{{ $product->category?->localized_name }}</span>
                                    </div>
                                @endif

                                @if ($product->track_inventory)
                                    <span class="absolute top-2 start-2 px-2.5 py-0.5 rounded-full text-[11px] font-bold shadow-sm {{ $isOut ? 'bg-rose-600 text-white' : ($isLow ? 'bg-amber-500 text-white' : 'bg-zinc-900/85 text-white') }}">
                                        کۆگا: {{ rtrim(rtrim($stock, '0'), '.') ?: '0' }} {{ $baseUnitSymbol }}
                                    </span>
                                @endif
                            </div>

                            {{-- Title & Price --}}
                            <div>
                                <div class="font-bold text-sm text-zinc-900 leading-snug line-clamp-1">
                                    {{ $product->localized_name }}
                                </div>
                                <div class="text-xs text-zinc-400 mt-0.5 flex items-center justify-between gap-1">
                                    <span>{{ $product->sku }}</span>
                                    @if ($pieceConversion)
                                        <span class="text-[10px] font-semibold text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded">
                                            1 {{ $sellingUnitSymbol }} = {{ rtrim(rtrim((string) $pieceConversion->to_base_factor, '0'), '.') }} {{ $baseUnitSymbol }}
                                        </span>
                                    @endif
                                </div>
                                <div class="mt-1.5 flex items-baseline justify-between">
                                    <span class="text-base font-extrabold text-[#A31621]">
                                        {{ \App\Support\Money::format($product->retail_price) }}
                                    </span>
                                    <span class="text-xs text-zinc-500">/ {{ $sellingUnitSymbol }}</span>
                                </div>
                            </div>

                            {{-- Add to Cart Button --}}
                            <button
                                type="button"
                                wire:click="addProductToCart({{ $product->id }}, '1.000')"
                                class="w-full py-2 px-3 rounded-xl border border-zinc-200 hover:bg-[#A31621] hover:text-white hover:border-[#A31621] text-zinc-800 font-bold text-xs transition flex items-center justify-center gap-1.5"
                            >
                                <span>+</span>
                                <span>زیادکردن بۆ سەبەتە</span>
                            </button>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Detail Transaction / Checkout Side Panel --}}
        <aside class="col-span-12 lg:col-span-5 xl:col-span-4 bg-white rounded-2xl border border-zinc-200 shadow-sm flex flex-col lg:overflow-hidden">
            {{-- Panel Header --}}
            <div class="px-4 py-3.5 border-b border-zinc-100 flex items-center justify-between gap-2">
                <h2 class="text-base font-extrabold text-zinc-900">
                    {{ $editingSaleId ? "دەستکاریکردنی {$editingInvoiceNumber}" : 'وردەکاری پسووڵە' }}
                </h2>
                <button
                    type="button"
                    wire:click="{{ $editingSaleId ? 'cancelEditingInvoice' : 'clearCart' }}"
                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-[#A31621] text-xs font-bold transition"
                >
                    {{ $editingSaleId ? '✕ پاشگەزبوونەوە' : '🗑 بەتاڵکردنەوە (ESC)' }}
                </button>
            </div>

            @if ($editingSaleId)
                <div class="mx-4 mt-3 p-3 rounded-xl bg-amber-50 border border-amber-300 space-y-2">
                    <div class="text-xs font-extrabold text-amber-900">
                        دۆخی دەستکاریکردن — {{ $editingInvoiceNumber }} (کۆگاو حساب بە خۆکار ڕێکدەخرێن)
                    </div>
                    <input
                        wire:model="correctionReason"
                        type="text"
                        placeholder="هۆکاری دەستکاریکردن بنووسە (پێویستە)..."
                        class="w-full rounded-lg bg-white border border-amber-300 px-3 py-1.5 text-xs text-zinc-900 focus:outline-none focus:border-[#A31621]"
                    />
                </div>
            @endif

            {{-- Alerts & Notifications --}}
            @if ($errorMessage)
                <div class="mx-4 mt-3 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
                    {{ $errorMessage }}
                </div>
            @endif

            @if ($lastSaleId)
                <div class="mx-4 mt-3 p-3 rounded-xl {{ $lastPrintFailed ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-rose-50 border-[#A31621]/30 text-zinc-900' }} border text-xs flex items-center justify-between gap-2">
                    <span class="font-bold">پسووڵە {{ $lastInvoiceNumber }} تۆمارکرا!</span>
                    <div class="flex gap-1.5">
                        <button
                            type="button"
                            wire:click="retryPrint"
                            class="px-2.5 py-1 rounded-lg bg-amber-600 text-white font-bold"
                        >
                            🔄 {{ __('erp.pos.retry_print') }}
                        </button>
                        <a
                            href="{{ route('erp.receipt.print', ['sale' => $lastSaleId]) }}"
                            target="_blank"
                            class="px-2.5 py-1 rounded-lg bg-[#A31621] text-white font-bold"
                        >
                            🖨 چاپ
                        </a>
                    </div>
                </div>
            @endif

            {{-- Optional Customer Name --}}
            <div class="px-4 pt-3">
                <input
                    wire:model="customerFreeName"
                    type="text"
                    placeholder="{{ __('erp.pos.customer_free_name') }}"
                    class="w-full rounded-xl bg-zinc-50 border border-zinc-200 focus:border-[#A31621] focus:bg-white px-3 py-2 text-xs text-zinc-900 placeholder:text-zinc-400 focus:outline-none transition"
                />
            </div>

            {{-- Cart Line Cards --}}
            <div class="flex-1 overflow-y-auto px-4 py-3 space-y-2.5">
                @forelse ($cart as $index => $line)
                    @php
                        $stepDelta = ($line['is_weight'] ?? true) ? 0.500 : 1.000;
                    @endphp
                    <div class="p-3 rounded-2xl bg-zinc-50/80 border border-zinc-200/80 space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-sm text-zinc-900 truncate">{{ $line['name'] }}</div>
                                <div class="flex items-center gap-1.5 mt-1 text-[11px] text-zinc-500">
                                    <span>نرخ:</span>
                                    <input
                                        type="number"
                                        step="1"
                                        min="0"
                                        value="{{ $line['unit_price'] }}"
                                        wire:change="updateLinePrice({{ $index }}, $event.target.value)"
                                        class="w-20 rounded-lg bg-white border border-zinc-200 px-2 py-0.5 text-xs font-bold text-zinc-800 text-center"
                                    />
                                    <span>/ {{ $line['unit'] }}</span>
                                </div>
                            </div>
                            <button
                                type="button"
                                wire:click="removeLine({{ $index }})"
                                class="w-7 h-7 rounded-lg bg-rose-100/80 hover:bg-[#A31621] text-[#A31621] hover:text-white flex items-center justify-center text-xs font-bold transition"
                            >
                                ✕
                            </button>
                        </div>

                        {{-- Stepper + Line Total --}}
                        <div class="flex items-center justify-between gap-2 pt-1">
                            <div class="inline-flex items-center gap-1 bg-white border border-zinc-200 rounded-xl p-0.5">
                                <button
                                    type="button"
                                    wire:click="stepQuantity({{ $index }}, -{{ $stepDelta }})"
                                    class="w-7 h-7 rounded-lg hover:bg-zinc-100 text-zinc-700 font-bold text-sm"
                                >
                                    −
                                </button>
                                <input
                                    type="number"
                                    step="{{ ($line['is_weight'] ?? true) ? '0.001' : '1' }}"
                                    min="{{ ($line['is_weight'] ?? true) ? '0.001' : '1' }}"
                                    value="{{ ($line['is_weight'] ?? true) ? $line['quantity'] : (rtrim(rtrim((string) $line['quantity'], '0'), '.') ?: '1') }}"
                                    wire:change="updateQuantity({{ $index }}, $event.target.value)"
                                    class="w-16 bg-transparent text-xs font-bold text-zinc-900 text-center focus:outline-none"
                                />
                                <button
                                    type="button"
                                    wire:click="stepQuantity({{ $index }}, {{ $stepDelta }})"
                                    class="w-7 h-7 rounded-lg bg-[#A31621] hover:bg-[#89111b] text-white font-bold text-sm"
                                >
                                    +
                                </button>
                            </div>

                            <div class="text-end">
                                <div class="font-extrabold text-sm text-zinc-900">
                                    {{ \App\Support\Money::format($line['line_total']) }}
                                </div>
                                @if (($line['discount'] ?? 0) > 0)
                                    <div class="text-[11px] text-[#A31621]">
                                        -{{ \App\Support\Money::format($line['discount']) }}
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if ($line['is_piece_converted'] ?? false)
                            @php
                                $deductedTotalKg = (float) $line['quantity'] * (float) ($line['conversion_factor'] ?? 1);
                            @endphp
                            <div class="flex items-center justify-between gap-2 text-[11px] text-amber-800 bg-amber-50/90 border border-amber-200/80 rounded-xl px-2.5 py-1.5">
                                <div class="flex items-center gap-1.5">
                                    <span>هەر {{ $line['unit'] }} =</span>
                                    <input
                                        type="number"
                                        step="0.001"
                                        min="0.001"
                                        value="{{ $line['conversion_factor'] ?? '0.500' }}"
                                        wire:change="updateLineConversionFactor({{ $index }}, $event.target.value)"
                                        class="w-16 rounded-lg bg-white border border-amber-300 px-1.5 py-0.5 text-xs font-bold text-zinc-900 text-center"
                                    />
                                    <span>{{ $line['base_unit'] ?? 'کگم' }}</span>
                                </div>
                                <span class="font-bold">
                                    کۆگا: -{{ rtrim(rtrim(number_format($deductedTotalKg, 3, '.', ''), '0'), '.') ?: '0' }} {{ $line['base_unit'] ?? 'کگم' }}
                                </span>
                            </div>
                        @endif

                        {{-- Compact Line Discount --}}
                        <div class="flex items-center gap-1.5 text-[11px] text-zinc-500 pt-1 border-t border-zinc-200/70">
                            <span>{{ __('erp.pos.item_discount') }}:</span>
                            <select
                                wire:change="updateLineDiscount({{ $index }}, $event.target.value, {{ $line['discount_value'] ?? 0 }})"
                                class="rounded-lg bg-white border border-zinc-200 px-1.5 py-0.5 text-[11px]"
                            >
                                <option value="fixed" @selected(($line['discount_type'] ?? 'fixed') === 'fixed')>IQD</option>
                                <option value="percentage" @selected(($line['discount_type'] ?? 'fixed') === 'percentage')>%</option>
                            </select>
                            <input
                                type="number"
                                step="0.1"
                                min="0"
                                value="{{ $line['discount_value'] ?? 0 }}"
                                wire:change="updateLineDiscount({{ $index }}, '{{ $line['discount_type'] ?? 'fixed' }}', $event.target.value)"
                                class="w-16 rounded-lg bg-white border border-zinc-200 px-2 py-0.5 text-[11px]"
                            />
                        </div>
                    </div>
                @empty
                    <div class="h-full flex flex-col items-center justify-center text-center text-zinc-400 text-sm py-10">
                        <div class="text-3xl mb-2">🛒</div>
                        <div>بارکۆد لێبدە یان کلیکی کاڵایەک بکە</div>
                    </div>
                @endforelse
            </div>

            {{-- Held Orders Strip --}}
            @if ($heldOrders->isNotEmpty())
                <div class="px-4 py-2 border-t border-zinc-100 bg-amber-50/70 flex items-center gap-2 overflow-x-auto">
                    <span class="text-xs text-amber-700 font-bold shrink-0">ڕاگیراوەکان:</span>
                    @foreach ($heldOrders as $held)
                        <button
                            type="button"
                            wire:click="resumeOrder({{ $held->id }})"
                            class="px-2.5 py-1 rounded-lg bg-white border border-amber-300 text-amber-800 text-xs font-semibold hover:bg-amber-100 whitespace-nowrap"
                        >
                            {{ $held->reference_label }}
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- Totals, Discount & Payment Area --}}
            <div class="p-4 border-t border-zinc-200 bg-zinc-50/70 space-y-3 shrink-0">
                {{-- Discount Banner / Toggle --}}
                <div class="bg-white rounded-xl border border-zinc-200 p-2.5 flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-zinc-700">{{ __('erp.pos.invoice_discount') }}</span>
                    <div class="flex items-center gap-1.5">
                        <select wire:model.live="invoiceDiscountType" class="rounded-lg bg-zinc-50 border border-zinc-200 px-2 py-1 text-xs font-semibold">
                            <option value="fixed">IQD</option>
                            <option value="percentage">%</option>
                        </select>
                        <input
                            wire:model.live="invoiceDiscountValue"
                            type="number"
                            step="0.1"
                            min="0"
                            class="w-24 rounded-lg bg-zinc-50 border border-zinc-200 px-2.5 py-1 text-xs font-bold text-center"
                        />
                    </div>
                </div>

                {{-- Financial Summary --}}
                <div class="bg-white rounded-xl border border-zinc-200 p-3 space-y-1.5 text-xs">
                    <div class="flex justify-between text-zinc-500">
                        <span>کۆی سەرەتایی</span>
                        <span class="font-semibold text-zinc-800">{{ \App\Support\Money::format($this->cartSubtotal) }}</span>
                    </div>
                    @if ($this->computedInvoiceDiscount > 0)
                        <div class="flex justify-between text-[#A31621]">
                            <span>{{ __('erp.fields.discount') }}</span>
                            <span class="font-bold">-{{ \App\Support\Money::format($this->computedInvoiceDiscount) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between items-baseline pt-2 border-t border-zinc-100 text-base font-extrabold text-zinc-900">
                        <span>کۆی گشتی</span>
                        <div class="text-end">
                            <span class="text-[#A31621]">{{ \App\Support\Money::format($this->cartTotal) }}</span>
                            @if ($this->cartTotalUsd)
                                <span class="text-xs font-bold text-zinc-500 ms-1">(${{ $this->cartTotalUsd }})</span>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Payment Inputs --}}
                <div class="grid grid-cols-3 gap-2 text-xs">
                    <div>
                        <label class="font-bold text-zinc-600 block mb-1">{{ __('erp.fields.payment_method') }}</label>
                        <select wire:model="paymentMethod" class="w-full rounded-xl bg-white border border-zinc-200 px-2.5 py-2 text-xs font-semibold">
                            <option value="pos_cash">{{ __('erp.payment_options.pos_cash') }}</option>
                            <option value="pos_card">{{ __('erp.payment_options.pos_card') }}</option>
                            <option value="pos_transfer">{{ __('erp.payment_options.pos_transfer') }}</option>
                            <option value="pos_mixed">{{ __('erp.payment_options.pos_mixed') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-zinc-600 block mb-1">وەرگیراو (دینار)</label>
                        <input
                            wire:model.live="receivedCash"
                            type="number"
                            min="0"
                            class="w-full rounded-xl bg-white border border-zinc-200 px-2.5 py-2 text-xs font-bold text-center"
                        />
                    </div>
                    <div>
                        <label class="font-bold text-zinc-600 block mb-1">وەرگیراو ($)</label>
                        <input
                            wire:model.live="receivedUsd"
                            type="number"
                            step="0.01"
                            min="0"
                            class="w-full rounded-xl bg-white border border-zinc-200 px-2.5 py-2 text-xs font-bold text-center"
                        />
                    </div>
                </div>

                @if ($receivedCash > 0 || $receivedUsd > 0)
                    <div class="flex justify-between items-center px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800">
                        <span>باقی بۆ گەڕاندنەوە</span>
                        <span>{{ \App\Support\Money::format($this->changeAmount) }}</span>
                    </div>
                @endif

                {{-- Primary MERON Red Checkout + Hold Actions --}}
                <div class="grid grid-cols-12 gap-2">
                    @if ($editingSaleId)
                        <button
                            type="button"
                            wire:click="cancelEditingInvoice"
                            class="col-span-4 py-3 rounded-xl bg-zinc-200 hover:bg-zinc-300 text-zinc-800 font-bold text-xs transition"
                        >
                            پاشگەزبوونەوە
                        </button>
                        <button
                            type="button"
                            wire:click="checkout"
                            wire:loading.attr="disabled"
                            class="col-span-8 py-3 rounded-xl bg-[#A31621] hover:bg-[#89111b] text-white font-extrabold text-sm shadow-sm transition"
                        >
                            پاشەکەوتکردنی دەستکاری (F4)
                        </button>
                    @else
                        <button
                            type="button"
                            wire:click="holdOrder"
                            class="col-span-4 py-3 rounded-xl bg-zinc-200 hover:bg-zinc-300 text-zinc-800 font-bold text-xs transition"
                        >
                            ڕاگرتن (F8)
                        </button>
                        <button
                            type="button"
                            wire:click="checkout"
                            wire:loading.attr="disabled"
                            class="col-span-8 py-3 rounded-xl bg-[#A31621] hover:bg-[#89111b] text-white font-extrabold text-sm shadow-sm transition"
                        >
                            تەواوکردنی فرۆشتن (F4)
                        </button>
                    @endif
                </div>
            </div>
        </aside>
    </div>

    {{-- Open / Close End-of-Day Shift Modal --}}
    @if ($showShiftModal)
        <div class="fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-zinc-200 shadow-xl p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold text-zinc-900">
                        {{ $openSession ? 'داخستنی سندوق و چاپکردنی پسووڵەی کۆتایی ڕۆژ' : 'کردنەوەی سندوقی کاشێر' }}
                    </h2>
                    <button type="button" wire:click="$set('showShiftModal', false)" class="w-8 h-8 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-600 font-bold">✕</button>
                </div>

                @if ($errorMessage)
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">{{ $errorMessage }}</div>
                @endif

                @if ($openSession && $shiftSummary)
                    <div class="grid grid-cols-2 gap-2 p-3 rounded-xl bg-zinc-50 border border-zinc-200 text-xs">
                        <div>
                            <div class="text-zinc-500">پارەی سەرەتایی</div>
                            <div class="font-bold text-zinc-900">{{ \App\Support\Money::format($shiftSummary['opening_balance']) }}</div>
                        </div>
                        <div>
                            <div class="text-zinc-500">ژمارەی پسووڵەکان</div>
                            <div class="font-bold text-zinc-900">{{ $shiftSummary['sales_count'] }}</div>
                        </div>
                        <div>
                            <div class="text-zinc-500">پارەی هاتوو (فرۆشتن)</div>
                            <div class="font-bold text-emerald-700">+{{ \App\Support\Money::format($shiftSummary['cash_in']) }}</div>
                        </div>
                        <div>
                            <div class="text-zinc-500">پارەی دەرچوو (خەرجی)</div>
                            <div class="font-bold text-rose-700">-{{ \App\Support\Money::format($shiftSummary['cash_out']) }}</div>
                        </div>
                        <div class="col-span-2 pt-2 border-t border-zinc-200 flex items-center justify-between">
                            <span class="font-bold text-zinc-700">کاشی چاوەڕوانکراو لە سندوق:</span>
                            <span class="text-sm font-extrabold text-[#A31621]">{{ \App\Support\Money::format($shiftSummary['expected_closing_balance']) }}</span>
                        </div>
                    </div>
                @endif

                <div>
                    <label class="block text-xs font-bold text-zinc-600 mb-1.5">
                        {{ $openSession ? 'کاشی ژمێردراو لە ناو سندوق (دینار)' : 'پارەی سەرەتایی ناو سندوق (دینار)' }}
                    </label>
                    <input
                        wire:model="shiftCashInput"
                        type="number"
                        min="0"
                        class="w-full rounded-xl bg-zinc-50 border border-zinc-300 px-3 py-2.5 text-base font-bold text-zinc-900"
                    />
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        wire:click="$set('showShiftModal', false)"
                        class="px-4 py-2 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-700 text-sm font-semibold"
                    >
                        پاشگەزبوونەوە
                    </button>
                    @if ($openSession)
                        <button
                            type="button"
                            wire:click="closeShift"
                            class="px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-sm"
                        >
                            داخستنی سندوق
                        </button>
                    @else
                        <button
                            type="button"
                            wire:click="openShift"
                            class="px-5 py-2 rounded-xl bg-[#A31621] hover:bg-[#89111b] text-white font-bold text-sm"
                        >
                            کردنەوەی سندوق
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- My Invoices Modal (Cashier 24h Window & Quick Reprint) --}}
    @if ($showMyInvoicesModal)
        <div class="fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="w-full max-w-3xl max-h-[85vh] flex flex-col rounded-2xl bg-white border border-zinc-200 shadow-xl p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold text-zinc-900">{{ __('erp.pos.my_invoices') }}</h2>
                    <button type="button" wire:click="$set('showMyInvoicesModal', false)" class="w-8 h-8 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-600 font-bold">✕</button>
                </div>

                <input
                    wire:model.live.debounce.200ms="myInvoicesSearch"
                    type="text"
                    placeholder="گەڕان بە ژمارەی پسووڵە یان ناوی کڕیار..."
                    class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm text-zinc-900"
                />

                <div class="flex-1 overflow-y-auto space-y-2">
                    @foreach ($myInvoices as $inv)
                        @php $denial = $currentUser ? $salePolicy->denialReason($currentUser, $inv) : null; @endphp
                        <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-200 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <div>
                                <div class="font-bold text-zinc-900">
                                    {{ $inv->invoice_number }}
                                    <span class="text-xs text-zinc-500">· {{ $inv->customer_free_name ?? $inv->customer_name_snapshot }}</span>
                                </div>
                                <div class="text-xs text-zinc-500">
                                    {{ \App\Support\LocaleHelper::formatDateTime($inv->sale_date) }} · <strong class="text-[#A31621]">{{ \App\Support\Money::format($inv->total_amount) }}</strong>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('erp.receipt.print', ['sale' => $inv->id]) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-[#A31621] text-white text-xs font-bold">
                                    🖨 چاپ
                                </a>
                                @if ($inv->revisions->isNotEmpty() || $inv->returns->isNotEmpty() || $inv->correctionOf || $inv->correctedBy)
                                    <button type="button" wire:click="openHistoryModal({{ $inv->id }})" class="px-3 py-1.5 rounded-lg bg-zinc-200 hover:bg-zinc-300 text-zinc-800 text-xs font-bold">
                                        🕒 مێژوو
                                    </button>
                                @endif
                                @if (($currentUser?->can('create_sale_return') ?? false) && $inv->status->value === 'confirmed')
                                    <button type="button" wire:click="openReturnModal({{ $inv->id }})" class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold">
                                        ↩ گەڕاندنەوە
                                    </button>
                                @endif
                                @if ($denial === null)
                                    <button type="button" wire:click="startEditingInvoice({{ $inv->id }})" class="px-3 py-1.5 rounded-lg bg-zinc-900 hover:bg-zinc-800 text-white text-xs font-bold">
                                        ✏️ دەستکاریکردن
                                    </button>
                                @else
                                    <span class="text-xs text-amber-700">{{ $denial }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- In-POS Sales Return Modal --}}
    @if ($returningSaleId)
        <div class="fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white border border-zinc-200 shadow-xl p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold text-zinc-900">{{ __('erp.nav_items.sales_returns') }}</h2>
                    <button type="button" wire:click="$set('returningSaleId', null)" class="w-8 h-8 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-600 font-bold">✕</button>
                </div>

                @if ($errorMessage)
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">{{ $errorMessage }}</div>
                @endif

                <div class="space-y-2 max-h-72 overflow-y-auto">
                    @foreach ($returnItems as $idx => $item)
                        <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-200 flex flex-wrap items-center justify-between gap-3 text-xs">
                            <label class="flex items-center gap-2 font-bold text-zinc-900">
                                <input type="checkbox" wire:model="returnItems.{{ $idx }}.selected" />
                                <span>{{ $item['name'] }} (ئەوپەڕی: {{ $item['max_quantity'] }} {{ $item['unit'] }})</span>
                            </label>
                            <div class="flex items-center gap-3">
                                <input type="number" step="0.001" min="0" max="{{ $item['max_quantity'] }}" wire:model="returnItems.{{ $idx }}.quantity" class="w-24 rounded-lg bg-white border border-zinc-300 px-2 py-1 text-center font-bold" />
                                <label class="flex items-center gap-1.5 text-zinc-700 font-semibold">
                                    <input type="checkbox" wire:model="returnItems.{{ $idx }}.is_resellable" />
                                    <span>گەڕانەوە بۆ کۆگا (شیاوی فرۆشتنەوەیە)</span>
                                </label>
                            </div>
                        </div>
                    @endforeach
                </div>

                <input wire:model="returnReason" type="text" placeholder="هۆکاری گەڕاندنەوە..." class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm text-zinc-900" />

                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('returningSaleId', null)" class="px-4 py-2 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-700 text-sm font-semibold">
                        پاشگەزبوونەوە
                    </button>
                    <button type="button" wire:click="submitPosReturn" class="px-5 py-2 rounded-xl bg-[#A31621] hover:bg-[#89111b] text-white font-bold text-sm">
                        {{ __('erp.actions.confirm') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- In-POS Revision & Audit History Modal --}}
    @if ($historySale)
        <div class="fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="w-full max-w-2xl max-h-[85vh] overflow-y-auto rounded-2xl bg-white border border-zinc-200 shadow-xl p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold text-zinc-900">{{ __('erp.fields.revision_history') }} — {{ $historySale->invoice_number }}</h2>
                    <button type="button" wire:click="$set('historySaleId', null)" class="w-8 h-8 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-600 font-bold">✕</button>
                </div>

                @include('filament.components.sale-history-modal', ['sale' => $historySale])
            </div>
        </div>
    @endif

    {{-- In-POS Change Selling Price Modal --}}
    @if ($showPriceModal)
        <div class="fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="w-full max-w-3xl max-h-[85vh] flex flex-col rounded-2xl bg-white border border-zinc-200 shadow-xl p-6 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-lg font-extrabold text-zinc-900">🏷 {{ __('erp.quick_actions.price_management') }}</h2>
                    <button type="button" wire:click="$set('showPriceModal', false)" class="w-8 h-8 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-600 font-bold">✕</button>
                </div>

                @if ($errorMessage)
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">{{ $errorMessage }}</div>
                @endif

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <input
                        wire:model.live.debounce.250ms="posPriceSearch"
                        type="text"
                        placeholder="گەڕان بە ناوی بەرهەم یان کۆد..."
                        class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm"
                    />
                    <input
                        wire:model="posPriceReason"
                        type="text"
                        placeholder="هۆکاری گۆڕینی نرخ (ئارەزوومەندانە)..."
                        class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm"
                    />
                </div>

                <div class="flex-1 overflow-y-auto border border-zinc-200 rounded-xl">
                    <table class="w-full text-xs border-collapse">
                        <thead class="bg-zinc-100 sticky top-0 text-zinc-700 font-bold">
                            <tr>
                                <th class="p-2.5 text-start">{{ __('erp.fields.product') }}</th>
                                <th class="p-2.5 text-center">{{ __('erp.nav_items.units') }}</th>
                                <th class="p-2.5 text-center">نرخی فرۆشتن (IQD)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            @foreach ($priceProducts as $p)
                                <tr>
                                    <td class="p-2.5 font-bold text-zinc-900">
                                        {{ $p->localized_name }}
                                        <span class="text-[10px] text-zinc-400 ms-1">{{ $p->sku }}</span>
                                    </td>
                                    <td class="p-2.5 text-center text-zinc-600">
                                        {{ $p->defaultSellingUnit?->localized_symbol ?? $p->baseUnit?->localized_symbol ?? 'کگم' }}
                                    </td>
                                    <td class="p-2.5 text-center">
                                        <input
                                            type="number"
                                            step="250"
                                            min="0"
                                            wire:model.defer="posPrices.{{ $p->id }}.retail_price"
                                            class="w-28 rounded-lg border border-zinc-300 bg-white px-2 py-1 text-center font-bold text-zinc-900"
                                        />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('showPriceModal', false)" class="px-4 py-2 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-700 text-sm font-semibold">
                        پاشگەزبوونەوە
                    </button>
                    <button type="button" wire:click="savePosPrices" class="px-5 py-2 rounded-xl bg-[#A31621] hover:bg-[#89111b] text-white font-bold text-sm">
                        {{ __('erp.actions.confirm') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- In-POS Expenses Modal --}}
    @if ($showExpenseModal)
        <div class="fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="w-full max-w-2xl max-h-[85vh] overflow-y-auto rounded-2xl bg-white border border-zinc-200 shadow-xl p-6 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-lg font-extrabold text-zinc-900">💸 {{ __('erp.quick_actions.expenses') }}</h2>
                    <button type="button" wire:click="$set('showExpenseModal', false)" class="w-8 h-8 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-600 font-bold">✕</button>
                </div>

                @if ($errorMessage)
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">{{ $errorMessage }}</div>
                @endif

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                    <div>
                        <label class="block text-xs font-bold text-zinc-600 mb-1">{{ __('erp.nav_items.expense_categories') }}</label>
                        <select wire:model="expenseCategoryId" class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm">
                            @foreach ($expenseCategories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name_ckb }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-zinc-600 mb-1">{{ __('erp.fields.currency') }}</label>
                        <select wire:model.live="expenseCurrency" class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm">
                            <option value="IQD">{{ __('erp.currencies.iqd') }}</option>
                            <option value="USD">{{ __('erp.currencies.usd') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-zinc-600 mb-1">{{ __('erp.fields.amount') }}</label>
                        <input type="number" step="0.01" min="0" wire:model="expenseAmount" class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm font-bold" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-zinc-600 mb-1">{{ __('erp.fields.financial_account') }}</label>
                        <select wire:model="expenseAccountId" class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm">
                            @foreach ($expenseAccounts as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name_ckb }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-zinc-600 mb-1">{{ __('erp.fields.description') }}</label>
                        <input type="text" wire:model="expenseDescription" placeholder="نموونە: گواستنەوە، پاککردنەوە، خواردن..." class="w-full rounded-xl bg-zinc-50 border border-zinc-200 px-3 py-2 text-sm" />
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('showExpenseModal', false)" class="px-4 py-2 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-700 text-sm font-semibold">
                        پاشگەزبوونەوە
                    </button>
                    <button type="button" wire:click="submitPosExpense" class="px-5 py-2 rounded-xl bg-[#A31621] hover:bg-[#89111b] text-white font-bold text-sm">
                        {{ __('erp.actions.confirm') }}
                    </button>
                </div>

                @if ($recentPosExpenses->isNotEmpty())
                    <div class="pt-3 border-t border-zinc-200 space-y-1.5">
                        <div class="text-xs font-bold text-zinc-600">خەرجییەکانی ئەمڕۆ:</div>
                        @foreach ($recentPosExpenses as $exp)
                            <div class="flex items-center justify-between text-xs bg-zinc-50 rounded-lg px-3 py-1.5">
                                <span><strong>{{ $exp->expense_number }}</strong> — {{ $exp->category?->name_ckb }} ({{ $exp->description }})</span>
                                <strong class="text-[#A31621]">{{ \App\Support\Money::format($exp->amount) }}</strong>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
