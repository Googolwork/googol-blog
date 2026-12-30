<x-filament-panels::page>
    @php($timezone = \App\Models\Setting::site()['timezone'])
    <div wire:poll.10s.visible>
        @forelse($this->records() as $record)
            <div class="border-b border-gray-200 dark:border-gray-700 py-4" wire:key="release-{{ $record->id }}">
                <div class="flex gap-3 justify-between">
                    <x-filament::badge :color="match($record->status) { 'published'=>'success', 'failed'=>'danger', default=>'gray' }">
                        {{ $record->statusLabel() }}
                    </x-filament::badge>
                    <time datetime="{{ $record->updated_at->toIso8601String() }}">{{ $record->updated_at->timezone($timezone)->format('Y-m-d H:i:s') }}</time>
                </div>
                <p class="text-sm text-gray-500">{{ $record->release_id ? '版本：'.$record->release_id : '任务：'.$record->id }}</p>
                <details @if($record->status === 'failed') open @endif>
                    <summary class="text-sm cursor-pointer">构建详情</summary>
                    <pre class="text-sm overflow-auto whitespace-pre-wrap">{{ $record->message }}</pre>
                </details>
            </div>
        @empty
            <p>尚无发布记录。</p>
        @endforelse
    </div>
</x-filament-panels::page>
