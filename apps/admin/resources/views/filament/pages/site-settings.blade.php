<x-filament-panels::page>
    <form wire:submit="save" style="display: grid; gap: 24px">
        {{ $this->form }}
        <div>
            <x-filament::button type="submit">保存设置</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
