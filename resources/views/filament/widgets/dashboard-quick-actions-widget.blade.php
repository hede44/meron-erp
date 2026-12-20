<x-filament-widgets::widget>
    <div class="erp-card" style="padding: 1rem;">
        <div style="font-weight: 700; font-size: 0.95rem; margin-bottom: 0.75rem; color: #A31621;">
            {{ __('erp.quick_actions.title') }}
        </div>
        <div class="meron-quick-grid">
            @foreach ($this->getButtons() as $button)
                <a
                    href="{{ $button['url'] }}"
                    @if ($button['new_tab']) target="_blank" @endif
                    class="meron-action-btn {{ $button['style'] }}"
                >
                    <x-filament::icon :icon="$button['icon']" class="meron-action-icon" />
                    <span>{{ $button['label'] }}</span>
                </a>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
