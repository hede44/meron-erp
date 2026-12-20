<?php

namespace App\Livewire\Display;

use App\Domain\Settings\SettingService;
use App\Events\PosDisplayUpdated;
use App\Models\PosTerminal;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Livewire\Component;

class CustomerDisplayComponent extends Component
{
    public PosTerminal $terminal;

    /** @var array<string, mixed> */
    public array $displayState = [];

    public function mount(PosTerminal $terminal): void
    {
        $this->terminal = $terminal;
        $this->refreshDisplay();
    }

    public function refreshDisplay(): void
    {
        $cached = Cache::get(PosDisplayUpdated::cacheKey($this->terminal->uuid));
        $this->displayState = is_array($cached)
            ? PosDisplayUpdated::sanitize($cached)
            : PosDisplayUpdated::sanitize(['state' => 'idle']);
    }

    public function render(SettingService $settings): View
    {
        return view('livewire.display.customer-display', [
            'businessName' => $settings->get('business_name_ckb', __('erp.app_name'), 'business'),
            'businessPhone' => $settings->get('business_phone', '', 'business'),
            'receiptFooter' => $settings->get('receipt_footer', '', 'business'),
        ])->layout('layouts.pos');
    }
}
