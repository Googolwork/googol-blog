<?php
namespace App\Filament\Resources\Support;
use App\Models\Content;
use App\Services\MarkdownImporter;
use Filament\Forms\Components\{DateTimePicker,FileUpload,Hidden,MarkdownEditor,Select,TagsInput,Textarea,TextInput,Toggle,ViewField};
use Illuminate\Support\Facades\Storage;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\{TextColumn,IconColumn};
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
abstract class ContentResourceBase extends Resource {
    protected static ?string $model = Content::class;
    abstract public static function contentKind(): string;
    public static function form(Schema $schema): Schema {
        return $schema->components([
            Hidden::make('kind')->default(fn()=>static::contentKind())->dehydrateStateUsing(fn()=>static::contentKind()),
            TextInput::make('title')->label('标题')->required()->maxLength(180),
            TextInput::make('slug')->label('地址')->helperText('仅小写字母、数字和连字符')->maxLength(180),
            Textarea::make('description')->label('摘要')->rows(3)->maxLength(500)->columnSpanFull(),
            FileUpload::make('markdown_import')->label('一键上传 Markdown')->helperText('导入后请核对标题、发布时间和可见性，再保存。')->acceptedFileTypes(['text/markdown','text/plain'])->maxSize(2048)->disk('local')->directory('imports')->dehydrated(false)->visible(fn()=>in_array(static::contentKind(),['article','project','diary'],true))->afterStateUpdated(function ($state, $set, FileUpload $component) {
                if (!$state) return;
                $path = is_string($state) ? Storage::disk('local')->path($state) : $state->getRealPath();
                if (!$path || !is_file($path)) return;
                try {
                    $data = app(MarkdownImporter::class)->parse(file_get_contents($path), \App\Models\Setting::site()['timezone']);
                } catch (\InvalidArgumentException $error) {
                    throw \Illuminate\Validation\ValidationException::withMessages([$component->getStatePath()=>$error->getMessage()]);
                }
                $set('title', $data['title']); $set('description', $data['description']); $set('body', $data['body']); $set('published_at', $data['published_at']); $set('status', $data['status']);
                // A document may restrict visibility, never make an existing private entry public.
                if ($data['visibility'] === 'private') $set('visibility', 'private');
                if (is_string($state)) Storage::disk('local')->delete($state);
            })->columnSpanFull(),
            MarkdownEditor::make('body')->label('正文 / Markdown')->disableToolbarButtons(['attachFiles'])->columnSpanFull(),
            TextInput::make('metadata.source_url')->label('源码地址')->url()->visible(fn()=>static::contentKind()==='project'),
            TextInput::make('metadata.demo_url')->label('演示地址')->url()->visible(fn()=>static::contentKind()==='project'),
            Select::make('metadata.demo_tool')->label('项目内嵌工具')->options(['palette'=>'拾色纸','dither'=>'像素暗房','typeset'=>'排版试验台'])->visible(fn()=>static::contentKind()==='project'),
            TagsInput::make('metadata.stack')->label('技术栈')->visible(fn()=>static::contentKind()==='project'),
            Select::make('metadata.project_status')->label('项目状态')->options(['active'=>'开发中','released'=>'已发布','archived'=>'已归档'])->visible(fn()=>static::contentKind()==='project'),
            TextInput::make('metadata.bilibili_url')->label('Bilibili 链接')->url()->visible(fn()=>static::contentKind()==='video'),
            TextInput::make('metadata.mood')->label('心情')->visible(fn()=>static::contentKind()==='diary'),
            Select::make('status')->label('状态')->options(['draft'=>'草稿','published'=>'已发布'])->default('draft')->required(),
            Select::make('visibility')->label('可见性')->options(['public'=>'公开','private'=>'私密'])->default('public')->required(),
            DateTimePicker::make('published_at')->label('发布时间')->timezone(\App\Models\Setting::site()['timezone'])->seconds(false),
            TagsInput::make('tags')->label('标签'),
            TextInput::make('sort_order')->label('排序')->numeric()->default(0),
            Toggle::make('featured')->label('精选'),
            Select::make('metadata.library_media')->label('从媒体库选择')->multiple()->options(fn()=>\App\Models\MediaAsset::pluck('title','path')->toArray())->searchable()->columnSpanFull(),
            FileUpload::make('media')->label(fn()=>static::contentKind()==='gallery'?'相册图片':'封面图片')
                ->multiple()->reorderable()->appendFiles()->imagePreviewHeight(static::contentKind()==='gallery'?'128':null)
                ->disk('local')->directory('media')->visibility('private')
                ->acceptedFileTypes(['image/jpeg','image/png','image/webp','image/gif'])->maxSize(12288)->columnSpanFull(),
            Textarea::make('metadata.image_captions')->label(fn()=>static::contentKind()==='gallery'?'图片说明（按相册顺序，每行一张）':'封面图片说明')->rows(fn()=>static::contentKind()==='gallery'?4:1)->maxLength(5000)->columnSpanFull(),
            ViewField::make('metadata.video_file')->label('本地视频（分片上传）')
                ->view('filament.forms.chunked-video-upload')->visible(fn()=>static::contentKind()==='video')
                ->rules(['nullable','string','regex:~^media/[a-zA-Z0-9_-]+\.(mp4|webm)$~D'])->columnSpanFull(),
        ]);
    }
    public static function table(Table $table): Table {
        return $table->defaultSort('updated_at', 'desc')->columns([
            TextColumn::make('title')->label('标题')->searchable()->sortable(),
            TextColumn::make('status')->label('状态')->badge()->sortable()
                ->formatStateUsing(fn ($state) => $state === 'draft' ? '草稿' : '已发布')
                ->color(fn ($state) => $state === 'draft' ? 'gray' : 'success'),
            TextColumn::make('visibility')->label('可见性')->badge()
                ->formatStateUsing(fn ($state) => $state === 'public' ? '公开' : '私密')
                ->color(fn ($state) => $state === 'public' ? 'primary' : 'warning'),
            IconColumn::make('featured')->label('精选')->boolean(),
            TextColumn::make('published_at')->label('发布时间')->dateTime('Y-m-d H:i', \App\Models\Setting::site()['timezone'])->sortable(),
            TextColumn::make('updated_at')->label('更新')->since()->sortable(),
        ])->filters([SelectFilter::make('status')->options(['draft'=>'草稿','published'=>'已发布']),SelectFilter::make('visibility')->options(['public'=>'公开','private'=>'私密'])])
        ->recordActions([\Filament\Actions\EditAction::make(),\Filament\Actions\DeleteAction::make()])
        ->toolbarActions([\Filament\Actions\BulkActionGroup::make([\Filament\Actions\DeleteBulkAction::make()])]);
    }
    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->where('kind',static::contentKind()); }
}
