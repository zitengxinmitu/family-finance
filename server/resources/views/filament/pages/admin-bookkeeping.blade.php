<x-filament-panels::page>
    <x-filament-panels::form wire:submit="submit">
        {{ $this->form }}

        <div class="flex items-center gap-3">
            <x-filament::button type="submit">
                保存流水
            </x-filament::button>
        </div>
    </x-filament-panels::form>
</x-filament-panels::page>
