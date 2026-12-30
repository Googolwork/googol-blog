<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\VersionStatus;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;

final class Maintenance extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;
    protected static ?string $title = '版本与备份';
    protected string $view = 'filament.pages.maintenance';

    public function setUpdates(bool $enabled): void
    {
        Setting::updateOrCreate(['key'=>'maintenance'], ['value'=>['updates'=>$enabled]]);
        if (!$enabled) Cache::forget('blog.latest-release');
        Notification::make()->title($enabled ? '已启用每日版本检查' : '已关闭版本检查')->success()->send();
    }

    public function refreshStatus(VersionStatus $status): void
    {
        if (!$status->enabled()) return;
        if ($status->refresh()) {
            Notification::make()->title('版本信息已更新')->success()->send();
        } else {
            Notification::make()->title('暂时无法获取版本信息，稍后重试')->warning()->send();
        }
    }
}
