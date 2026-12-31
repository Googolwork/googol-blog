<x-filament-panels::page>
    <div wire:poll.10s.visible style="display:grid;gap:1.25rem;min-width:0">
        @php
            $policy = app(\App\Services\ReleasePolicy::class);
            $report = $policy->inventory();
            $targets = $policy->allowedTargets('rollback');
            $timezone = \App\Models\Setting::site()['timezone'];
            $versions = collect($report['entries'] ?? [])->keyBy('id');
            $fmt = fn ($value) => \Illuminate\Support\Number::fileSize(max(0,$value),precision:1);
        @endphp
        @if($policy->blocked())
            <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="warning">
                <x-slot name="heading">撤回中，源站静态页面已暂停访问</x-slot>
                最新版本发布后将恢复访问。若构建失败，请修复后重新发布。外部 CDN 和浏览器缓存需要单独处理。
            </x-filament::section>
        @elseif(!empty($report['shared_after_removal']))
            <x-filament::section icon="heroicon-o-link" icon-color="warning">
                <x-slot name="heading">仍有 {{ $report['shared_after_removal'] }} 个共享附件可公开访问</x-slot>
                本次已移除部分引用，其他公开内容或页面插画仍在使用这些附件。如需完全撤回，请同时移除其他引用并检查 CDN 缓存。
            </x-filament::section>
        @endif
        <x-filament::section>
            <x-slot name="heading">发布卷 · 媒体空间</x-slot>
            @if ($report)
                <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:1rem">
                    @foreach(['文件占用'=>$report['bytes'], '共享节省'=>$report['logical']-$report['bytes'], '预计可回收'=>$report['reclaimable'], '磁盘可用'=>$report['free']] as $label => $bytes)
                        <div><dt class="text-sm text-gray-500">{{ $label }}</dt>
                            <dd style="font-variant-numeric:tabular-nums;font-weight:600;font-size:1.2rem">{{ $fmt($bytes) }}</dd></div>
                    @endforeach
                </dl>
                <p class="text-sm text-gray-500" style="margin-top:1rem">
                    {{ \Carbon\Carbon::parse($report['generated_at'])->timezone($timezone)->format('m-d H:i') }} 统计 ·
                    不含私有原件、旧版与页面文件 · 仅归档 {{ $report['legacy'] }} 版
                    @if($report['copied']) · {{ $report['copied'] }} 个文件使用复制模式 @endif
                </p>
            @else
                <p class="text-sm text-gray-500">等待构建器上报版本清单</p>
            @endif
        </x-filament::section>
        @if($versions->isNotEmpty())
            <x-filament::section collapsible>
                <x-slot name="heading">静态版本 · {{ $versions->count() }}</x-slot>
                <div style="max-height:20rem;overflow:auto">
                    @foreach($versions as $version)
                        <div wire:key="v-{{ $version['id'] }}" style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;padding:.55rem 0">
                            <time class="text-sm">{{ \Carbon\Carbon::parse($version['created_at'])->timezone($timezone)->format('Y-m-d H:i:s') }}</time>
                            <code class="text-sm" title="{{ $version['id'] }}">{{ substr($version['id'],0,8) }}</code>
                            @if($version['current'])
                                <x-filament::badge color="success">当前版</x-filament::badge>
                            @elseif($version['retired'])
                                <x-filament::badge color="warning">已隔离</x-filament::badge>
                            @elseif(!($version['activated'] ?? true))
                                <x-filament::badge color="warning">未成功上线</x-filament::badge>
                            @elseif(isset($targets[$version['id']]))
                                <x-filament::badge color="gray">可回滚</x-filament::badge>
                            @else
                                <x-filament::badge color="gray">公开权限已变更</x-filament::badge>
                            @endif
                            @if($version['pinned'])<x-filament::badge>已锁定</x-filament::badge>@endif
                            @if($version['candidate'])<x-filament::badge color="warning">待隔离</x-filament::badge>@endif
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
        <x-filament::section>
            <x-slot name="heading">操作记录</x-slot>
            @forelse(\App\Models\Publication::latest()->limit(50)->get() as $record)
                <div wire:key="release-{{ $record->id }}" style="padding:.65rem 0">
                    <div style="display:flex;gap:.8rem;align-items:center;flex-wrap:wrap">
                        <x-filament::badge :color="match($record->status) { 'published','completed'=>'success', 'failed'=>'danger', default=>'gray' }">{{ $record->statusLabel() }}</x-filament::badge>
                        <time class="text-sm">{{ $record->updated_at->timezone($timezone)->format('Y-m-d H:i:s') }}</time>
                        <code class="text-sm">{{ substr($record->release_id ?? $record->id,0,8) }}</code>
                    </div>
                    <details @if($record->status === 'failed') open @endif style="margin-top:.5rem">
                        <summary class="text-sm text-gray-500" style="cursor:pointer">任务详情</summary>
                        <pre style="overflow:auto;overflow-wrap:anywhere;white-space:pre-wrap;max-height:16rem;font-size:.8rem">{{ $record->message }}</pre>
                    </details>
                </div>
            @empty
                <p>尚无发布记录。</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
