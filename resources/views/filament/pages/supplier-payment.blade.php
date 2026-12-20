<x-filament-panels::page>
    <form wire:submit="submitPayment" class="space-y-6">
        {{ $this->form }}

        <div class="flex justify-end">
            <x-filament::button type="submit" color="success" size="lg">
                {{ __('erp.actions.confirm') }}
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
