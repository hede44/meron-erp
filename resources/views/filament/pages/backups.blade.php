<x-filament-panels::page>
    <div class="erp-toolbar">
        <div></div>
        <x-filament::button wire:click="createBackup" color="success" icon="heroicon-o-circle-stack">
            {{ app()->getLocale() === 'ckb' ? 'دروستکردنی بەکاپ ئێستا' : 'Create Database Backup Now' }}
        </x-filament::button>
    </div>

    <div class="erp-table-wrap">
        <table class="erp-table">
            <thead>
                <tr>
                    <th>{{ __('erp.nav_items.backups') }}</th>
                    <th class="text-end">{{ app()->getLocale() === 'ckb' ? 'قەبارە' : 'Size' }}</th>
                    <th class="text-end">{{ __('erp.fields.created_at') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($backups as $backup)
                    <tr>
                        <td style="font-family: monospace; font-size: 0.8rem;">{{ $backup['name'] }}</td>
                        <td class="text-end">{{ number_format($backup['size'] / 1024, 1) }} KB</td>
                        <td class="text-end">{{ $backup['modified_at'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center erp-text-muted" style="padding: 2rem;">
                            {{ app()->getLocale() === 'ckb' ? 'هیچ بەکاپێک هێشتا دروست نەکراوە.' : 'No backups created yet.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
