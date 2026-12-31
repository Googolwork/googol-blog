<x-filament-panels::page>
    @php
        $state = app(\App\Services\VersionStatus::class)->report();
        $zone = \App\Models\Setting::site()['timezone'];
    @endphp
    <x-filament::section icon="heroicon-o-server-stack">
        <x-slot name="heading">GOOGOL Blog · {{ $state['version'] }}</x-slot>
        <x-slot name="description">{{ $state['engine'] }} · Docker Compose</x-slot>
        <div style="display:grid;gap:.85rem">
            <label style="display:flex;align-items:center;gap:.55rem">
                <input type="checkbox" @checked($state['enabled']) wire:change="setUpdates($event.target.checked)" wire:loading.attr="disabled">
                每天从 GitHub 检查稳定版本
            </label>
            @if($state['enabled'])
                <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
                    <x-filament::button wire:click="refreshStatus" icon="heroicon-o-arrow-path" color="gray">立即检查</x-filament::button>
                    @if($state['latest'])
                        <span class="text-sm">
                            {{ \Carbon\Carbon::parse($state['latest']['at'])->timezone($zone)->format('Y-m-d H:i') }} ·
                            {{ $state['latest']['version'] ? ($state['update']?'可升级到 ':'最新稳定版本 ').$state['latest']['version'] : '暂无稳定版本' }}
                        </span>
                    @endif
                </div>
            @endif
            <div><x-filament::link href="https://github.com/Googolwork/googol-blog/releases" target="_blank" icon="heroicon-o-arrow-top-right-on-square">发行包与升级指南</x-filament::link></div>
        </div>
    </x-filament::section>
    <x-filament::section icon="heroicon-o-circle-stack">
        <x-slot name="heading">最近一次本机整站备份</x-slot>
        <div style="display:grid;gap:.8rem">
            <div style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap">
                {{ $state['backup'] ? \Carbon\Carbon::createFromTimestamp($state['backup'])->timezone($zone)->format('Y-m-d H:i:s') : '暂无记录' }}
                <x-filament::badge :color="$state['recent'] ? 'success' : 'warning'">
                    {{ $state['recent'] ? '24 小时内已校验' : '升级前需新备份' }}
                </x-filament::badge>
            </div>
            <p class="text-sm text-gray-500">仅记录主机工具上次成功校验的时间。异地副本与可恢复性需在主机另行核实。</p>
            <div><x-filament::link href="https://github.com/Googolwork/googol-blog/blob/feature/v1-release/docs/recovery.md" target="_blank" icon="heroicon-o-arrow-top-right-on-square">备份与恢复手册</x-filament::link></div>
        </div>
    </x-filament::section>
</x-filament-panels::page>
