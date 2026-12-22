<x-filament-panels::page>
    <x-filament-panels::form wire:submit="export">
        {{ $this->form }}

        <div class="flex items-center gap-3">
            <x-filament::button type="submit" icon="heroicon-o-arrow-down-tray">
                导出 CSV
            </x-filament::button>
        </div>
    </x-filament-panels::form>
</x-filament-panels::page>
