<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div x-data="googolVideoUpload({ state: $wire.$entangle('{{ $getStatePath() }}'), user: {{ auth()->id() }} })" x-on:submit.window.capture="if (pending) { $event.preventDefault(); $event.stopImmediatePropagation(); message = '请等待上传完成，或取消上传后再保存。' }" style="display:grid;gap:12px">
        <input type="file" accept="video/mp4,video/webm" aria-label="选择本地视频" x-on:change="select($event.target.files[0])" :disabled="busy" />
        <p style="font-size:13px;color:#64748b">MP4 / WebM，最大 500 MiB</p>
        <template x-if="filename"><p x-text="filename"></p></template>
        <div x-show="filename" style="display:flex;align-items:center;gap:12px">
            <progress :value="percent" max="100" style="width:100%" aria-label="视频上传进度"></progress>
            <span x-text="percent + '%'" style="min-width:42px"></span>
        </div>
        <p role="status" x-text="message"></p>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            <button type="button" x-show="busy" x-on:click="pause()" style="border:1px solid #9ca3af;padding:6px 12px;border-radius:4px">暂停</button>
            <button type="button" x-show="filename && !busy && percent < 100" x-on:click="start()" style="border:1px solid #9ca3af;padding:6px 12px;border-radius:4px">继续 / 重试</button>
            <button type="button" x-show="filename && !busy && percent < 100" x-on:click="cancel()" style="border:1px solid #9ca3af;padding:6px 12px;border-radius:4px">取消上传</button>
            <button type="button" x-show="state && !busy" x-on:click="state = null; message = ''; filename = ''; percent = 0" style="border:1px solid #9ca3af;padding:6px 12px;border-radius:4px">移除视频</button>
        </div>
        <template x-if="state && state.startsWith('media/')"><video controls preload="metadata" :src="'/private-media/' + state" style="width:100%;max-height:240px"></video></template>
    </div>
</x-dynamic-component>
