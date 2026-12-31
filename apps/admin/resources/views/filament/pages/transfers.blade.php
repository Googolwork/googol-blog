<x-filament-panels::page>
    @php
        $pending = session('transfer');
        $batch = \App\Models\ContentBatch::where('sample',true)->latest('id')->first();
        $preview = $pending && $pending['owner'] === auth()->id() && $pending['expires'] >= time() ? $pending['preview'] : null;
    @endphp
    <style>
        .transfer-form { display:grid; gap:.85rem; min-width:0; }
        .transfer-form label { display:flex; align-items:baseline; gap:.55rem; font-size:.9rem; }
        .transfer-form input[type=checkbox], .transfer-form input[type=radio] { accent-color:var(--primary-600); flex:none; }
        .transfer-grid { display:grid; gap:1.5rem; grid-template-columns:repeat(auto-fit,minmax(min(20rem,100%),1fr)); }
        .transfer-actions { display:flex; gap:.75rem; flex-wrap:wrap; align-items:center; }
        .transfer-form .transfer-picker { position:relative; min-width:0; align-items:center; cursor:pointer; }
        .transfer-picker input[type=file] { position:absolute; inset:0; width:100%; height:100%; opacity:0; cursor:pointer; }
        .transfer-picker strong { flex:none; padding:.45rem .75rem; border:1px solid #8886; border-radius:6px; font-weight:500; }
        .transfer-picker:hover strong { border-color:currentColor; }
        .transfer-picker:focus-within strong { outline:2px solid var(--primary-600); outline-offset:2px; }
        .transfer-picker span { overflow:hidden; white-space:nowrap; text-overflow:ellipsis; }
        .transfer-report { display:grid; gap:.45rem; overflow-wrap:anywhere; font-size:.9rem; }
    </style>
    @if(session('transfer_ok') || session('transfer_error') || $errors->any())
        <div role="status">
            <x-filament::badge :color="session('transfer_ok') ? 'success' : 'danger'">
                {{ session('transfer_ok') ?? session('transfer_error') ?? $errors->first() }}
            </x-filament::badge>
        </div>
    @endif
    @if($preview)
        <x-filament::section icon="heroicon-o-document-magnifying-glass">
            <x-slot name="heading">{{ $pending['sample'] ? '示例预览 · 沿着潮线走' : '导入预览' }}</x-slot>
            <form class="transfer-form" method="post" action="{{ route('transfers.confirm') }}">
                @csrf
                <input type="hidden" name="id" value="{{ $pending['id'] }}">
                <div class="transfer-report">
                    <div class="transfer-actions">
                        @foreach($preview['kinds'] as $kind => $n)
                            <x-filament::badge color="gray">{{ $kind }} {{ $n }}</x-filament::badge>
                        @endforeach
                        <span>{{ $preview['media'] }} 个附件 · {{ \Illuminate\Support\Number::fileSize($preview['bytes'], precision:1) }} · {{ $preview['timezone'] }}</span>
                    </div>
                    <div class="transfer-actions">
                        @foreach($preview['states'] as $state => $n)
                            <span>{{ $state }} {{ $n }}</span>
                        @endforeach
                    </div>
                    @if($preview['already'])
                        <p>该包已经导入，不会重复创建内容。</p>
                    @elseif($preview['conflicts'])
                        <p>{{ $preview['conflicts'] }} 个地址冲突：{{ implode('、',$preview['examples']) }}</p>
                        <div class="transfer-actions">
                            <label><input type="radio" name="conflicts" value="skip" checked>跳过同名内容</label>
                            <label><input type="radio" name="conflicts" value="rename">为新内容添加编号</label>
                        </div>
                    @else
                        <p>没有地址冲突</p>
                    @endif
                </div>
                @if($preview['display'] && !$preview['already'])
                    <label><input type="checkbox" name="display" value="1">
                        {{ $pending['sample'] ? '使用示例的日间、夜间首页插画' : '应用包内的展示配置，替换对应插画或首页文章数' }}
                    </label>
                @endif
                <div class="transfer-actions">
                    @unless($preview['already'])
                        <x-filament::button type="submit" icon="heroicon-o-arrow-down-tray">确认导入</x-filament::button>
                    @endunless
                    <x-filament::button type="submit" name="cancel" value="1" color="gray">取消预览</x-filament::button>
                </div>
            </form>
        </x-filament::section>
    @else
        <x-filament::section icon="heroicon-o-book-open">
            <x-slot name="heading">示例站 · 沿着潮线走</x-slot>
            <x-slot name="description">3 篇文章、1 个项目、1 篇日记、1 组相册、1 支短片</x-slot>
            @if($batch)
                <form method="post" class="transfer-form" action="{{ route('transfers.undo') }}">
                    @csrf
                    <input type="hidden" name="batch" value="{{ $batch->id }}">
                    <label><input type="checkbox" name="confirm" value="1" required>仅移除未改动的示例，保留已编辑的内容和其他条目引用的附件</label>
                    <div><x-filament::button type="submit" color="danger" icon="heroicon-o-arrow-uturn-left">撤销示例</x-filament::button></div>
                </form>
            @else
                <form method="post" action="{{ route('transfers.preview') }}">
                    @csrf
                    <input type="hidden" name="sample" value="1">
                    <x-filament::button type="submit" icon="heroicon-o-eye">预览示例</x-filament::button>
                </form>
            @endif
        </x-filament::section>
    @endif
    <div class="transfer-grid">
        <x-filament::section icon="heroicon-o-arrow-down-on-square">
            <x-slot name="heading">导入内容包</x-slot>
            <x-slot name="description">GOOGOL Blog ZIP · 最多 512 MiB · 预览保留 30 分钟</x-slot>
            <form class="transfer-form" method="post" enctype="multipart/form-data" action="{{ route('transfers.preview') }}">
                @csrf
                <label class="transfer-picker" x-data="{filename: ''}">
                    <input type="file" name="archive" required aria-label="选择内容包" accept=".zip,application/zip"
                           x-on:change="filename = $event.target.files[0]?.name || ''">
                    <strong>选择 ZIP</strong>
                    <span aria-live="polite" x-text="filename || '未选择文件'" x-bind:title="filename">未选择文件</span>
                </label>
                <div><x-filament::button type="submit" icon="heroicon-o-document-magnifying-glass" color="gray">检查并预览</x-filament::button></div>
            </form>
        </x-filament::section>
        <x-filament::section icon="heroicon-o-arrow-up-on-square">
            <x-slot name="heading">导出内容包</x-slot>
            <x-slot name="description">默认仅含已公开的 Markdown、结构化字段与附件原件</x-slot>
            <form method="post" action="{{ route('transfers.export') }}" class="transfer-form" x-data="{includePrivate:false}">
                @csrf
                <label><input type="checkbox" name="display" value="1">包含页面插画、首页文章数</label>
                <label><input type="checkbox" name="nonpublic" value="1" x-model="includePrivate">包含草稿、定时和私密内容</label>
                <label x-show="includePrivate" x-cloak><input type="checkbox" name="confirm_private" value="1" x-bind:required="includePrivate">确认导出未公开内容，文件需妥善保管</label>
                <div><x-filament::button type="submit" color="gray" icon="heroicon-o-arrow-down-tray">下载 ZIP</x-filament::button></div>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
