<div class="min-h-screen flex flex-col justify-between p-8 bg-slate-950 text-white" wire:poll.1500ms="refreshDisplay">
    <header class="flex items-center justify-between border-b border-slate-800 pb-4">
        <div class="flex items-center gap-4">
            <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" class="h-14 w-auto object-contain bg-white rounded-xl p-1.5" />
            <div>
                <h1 class="text-3xl font-bold text-rose-400">{{ $businessName }}</h1>
                <p class="text-slate-400 text-sm mt-1">{{ $terminal->name }} @if($businessPhone) · {{ $businessPhone }} @endif</p>
            </div>
        </div>
        <div class="text-end text-sm text-slate-400">
            {{ \App\Support\LocaleHelper::formatDateTime(now()) }}
        </div>
    </header>

    @php($state = $displayState['state'] ?? 'idle')

    @if ($state === 'idle' || empty($displayState['items']))
        <main class="flex-1 flex flex-col items-center justify-center text-center py-16">
            <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" class="h-32 w-auto object-contain bg-white/95 rounded-2xl p-4 mb-5 shadow-lg" />
            <div class="text-4xl font-bold text-rose-400 mb-3">{{ $businessName }}</div>
            <p class="text-2xl text-slate-300">بەخێربێن — Welcome</p>
            <p class="text-slate-400 mt-3">{{ $receiptFooter }}</p>
        </main>
    @else
        <main class="flex-1 py-6 space-y-4">
            <div class="rounded-2xl bg-slate-900 border border-slate-800 overflow-hidden">
                <table class="w-full text-start">
                    <thead class="bg-slate-800/80 text-slate-300 text-sm">
                        <tr>
                            <th class="p-4 text-start">Product</th>
                            <th class="p-4 text-center">Qty / Weight</th>
                            <th class="p-4 text-end">Unit Price</th>
                            <th class="p-4 text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800 text-lg">
                        @foreach ($displayState['items'] as $item)
                            <tr>
                                <td class="p-4 font-semibold">{{ $item['name'] }}</td>
                                <td class="p-4 text-center">{{ $item['quantity'] }} {{ $item['unit'] }}</td>
                                <td class="p-4 text-end">{{ \App\Support\Money::format($item['unit_price']) }}</td>
                                <td class="p-4 text-end font-bold text-emerald-400">{{ \App\Support\Money::format($item['line_total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="grid grid-cols-3 gap-4">
                <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800">
                    <div class="text-slate-400 text-sm">Total</div>
                    <div class="text-3xl font-bold text-emerald-400 mt-1">
                        {{ \App\Support\Money::format($displayState['total'] ?? 0) }}
                    </div>
                </div>
                <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800">
                    <div class="text-slate-400 text-sm">Received</div>
                    <div class="text-3xl font-bold text-white mt-1">
                        {{ \App\Support\Money::format($displayState['received'] ?? 0) }}
                    </div>
                </div>
                <div class="p-5 rounded-2xl bg-slate-900 border border-slate-800">
                    <div class="text-slate-400 text-sm">Change</div>
                    <div class="text-3xl font-bold text-amber-400 mt-1">
                        {{ \App\Support\Money::format($displayState['change'] ?? 0) }}
                    </div>
                </div>
            </div>

            @if ($state === 'completed')
                <div class="p-4 rounded-2xl bg-emerald-600/20 border border-emerald-500/40 text-center text-2xl font-bold text-emerald-300">
                    سوپاس بۆ کڕینەکەتان — Thank you! ({{ $displayState['invoice_number'] }})
                </div>
            @endif
        </main>
    @endif

    <footer class="border-t border-slate-800 pt-3 text-center text-xs text-slate-500">
        {{ $receiptFooter }}
    </footer>
</div>
