<?php

namespace App\Filament\Resources\Media;

use App\Filament\Resources\Media\Pages\ManageMedia;
use App\Models\MediaAsset;
use App\Models\Setting;
use Filament\Actions\{DeleteAction, EditAction};
use Filament\Forms\Components\{FileUpload, TextInput};
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\{ImageColumn, TextColumn};
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MediaResource extends Resource
{
    protected static ?string $model = MediaAsset::class;
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;
    protected static ?string $navigationLabel = '媒体库';
    protected static ?string $modelLabel = '媒体';
    protected static ?string $pluralModelLabel = '媒体';
    protected static string|\UnitEnum|null $navigationGroup = '媒体';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('名称')->required()->maxLength(150),
            FileUpload::make('path')->label('文件')->disk('local')->directory('media')->visibility('private')
                ->acceptedFileTypes(['image/jpeg','image/png','image/webp','image/gif','video/mp4','video/webm'])
                ->maxSize(512000)->required()->helperText('大视频请使用视频栏目中的分片上传。'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            ImageColumn::make('preview')->label('预览')
                ->state(fn (MediaAsset $record) => $record->isVideo() ? null : url('/private-media/'.$record->path))
                ->imageWidth(96)->imageHeight(54)->extraImgAttributes(['loading'=>'lazy'])
                ->url(fn (MediaAsset $record) => url('/private-media/'.$record->path))->openUrlInNewTab(),
            TextColumn::make('title')->label('名称')->searchable()->sortable()->wrap(),
            TextColumn::make('format')->label('格式')->badge()
                ->state(fn (MediaAsset $record) => strtoupper(pathinfo($record->path, PATHINFO_EXTENSION)))
                ->color(fn (MediaAsset $record) => $record->isVideo() ? 'warning' : 'gray'),
            TextColumn::make('path')->label('路径')->copyable()->searchable()->toggleable(isToggledHiddenByDefault:true),
            TextColumn::make('created_at')->label('上传时间')->dateTime('Y-m-d H:i',Setting::site()['timezone'])->sortable(),
        ])->filters([
            SelectFilter::make('type')->label('文件类型')->options(['image'=>'图片','video'=>'视频'])
                ->query(function (Builder $query, array $data) {
                    return match ($data['value'] ?? null) {
                        'video' => $query->where(fn (Builder $q) => $q->whereLike('path', '%.mp4')->orWhereLike('path', '%.webm')),
                        'image' => $query->whereNotLike('path', '%.mp4')->whereNotLike('path', '%.webm'),
                        default => $query,
                    };
                }),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index'=>ManageMedia::route('/')];
    }
}
