<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Diaries\DiaryResource;
use App\Filament\Resources\Galleries\GalleryResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Videos\VideoResource;
use App\Models\Content;
use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentContent extends TableWidget
{
    protected static ?int $sort = 2;
    protected int|string|array $columnSpan = 'full';

    private const RESOURCES = [
        'article' => ArticleResource::class,
        'project' => ProjectResource::class,
        'diary' => DiaryResource::class,
        'gallery' => GalleryResource::class,
        'video' => VideoResource::class,
    ];

    public function table(Table $table): Table
    {
        return $table->heading('最近编辑')
            ->query(Content::query()->whereIn('kind', array_keys(self::RESOURCES)))
            ->defaultSort('updated_at', 'desc')
            ->paginated([8, 20])
            ->emptyStateHeading('尚未创建内容')
            ->headerActions([
                Action::make('sample')->label('导入示例')->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn () => !Content::exists())->url(\App\Filament\Pages\Transfers::getUrl())->color('gray'),
                Action::make('newArticle')->label('写文章')->icon(Heroicon::OutlinedPencilSquare)
                    ->url(ArticleResource::getUrl(parameters: ['action' => 'create'])),
                Action::make('site')->label('访问网站')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(url('/'))->openUrlInNewTab()->color('gray'),
            ])
            ->columns([
                TextColumn::make('title')->label('标题')->searchable()->wrap(),
                TextColumn::make('kind')->label('栏目')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => self::RESOURCES[$state]::getModelLabel()),
                TextColumn::make('status')->label('状态')->badge()
                    ->state(fn (Content $record) => $record->editorialState())
                    ->color(fn (string $state) => match ($state) {
                        '公开' => 'success', '定时' => 'warning', default => 'gray',
                    }),
                TextColumn::make('updated_at')->label('更新时间')
                    ->dateTime('Y-m-d H:i', Setting::site()['timezone'])->sortable(),
            ])
            ->recordActions([
                Action::make('editContent')->label('编辑')->icon(Heroicon::OutlinedPencil)
                    ->url(fn (Content $record) => self::RESOURCES[$record->kind]::getUrl(parameters: [
                        'tableAction' => 'edit', 'tableActionRecord' => $record->getKey(),
                    ])),
            ]);
    }
}
