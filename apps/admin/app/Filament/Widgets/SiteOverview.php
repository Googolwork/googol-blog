<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Publishing;
use App\Filament\Resources\Guestbook\GuestbookResource;
use App\Filament\Resources\Media\MediaResource;
use App\Models\{Content, GuestbookEntry, MediaAsset, Publication};
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SiteOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;
    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $counts = Content::publiclyVisible()->selectRaw('kind, count(*) as total')
            ->groupBy('kind')->pluck('total', 'kind');
        $pending = GuestbookEntry::where('status', 'pending')->count();
        $build = Publication::whereIn('operation', ['publish','rollback'])->latest()->first(['status', 'updated_at']);

        return [
            Stat::make('公开内容', $counts->sum())->icon(Heroicon::OutlinedDocumentText)
                ->description(($counts['article'] ?? 0).' 篇文章 · '.($counts['project'] ?? 0).' 个项目')
                ->url(url('/'))->openUrlInNewTab(),
            Stat::make('媒体库', MediaAsset::count())->icon(Heroicon::OutlinedPhoto)
                ->description('图片与视频')->url(MediaResource::getUrl()),
            Stat::make('待审核留言', $pending)->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->description('查看留言')->color($pending ? 'warning' : 'gray')->url(GuestbookResource::getUrl()),
            Stat::make('最近构建', $build?->statusLabel() ?? '暂无记录')
                ->icon(Heroicon::OutlinedCloudArrowUp)
                ->description($build?->updated_at?->diffForHumans() ?? '发布中心')
                ->color(match ($build?->status) {
                    'failed' => 'danger', 'published' => 'success', default => 'gray',
                })->url(Publishing::getUrl()),
        ];
    }
}
