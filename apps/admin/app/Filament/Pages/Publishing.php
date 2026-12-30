<?php

namespace App\Filament\Pages;

use App\Models\Publication;
use App\Services\{Publisher, ReleasePolicy};
use Filament\Actions\{Action, ActionGroup};
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpKernel\Exception\HttpException;

class Publishing extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCloudArrowUp;
    protected static ?string $title = '发布中心';
    protected string $view = 'filament.pages.publishing';

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('preview')->label('刷新容量预估')->icon(Heroicon::OutlinedArrowPath)
                    ->action(fn () => $this->submit('preview')),
                $this->targetAction('pin', '锁定版本', Heroicon::OutlinedLockClosed),
                $this->targetAction('unpin', '解除锁定', Heroicon::OutlinedLockOpen),
                Action::make('prune')->label('清理历史版本')->icon(Heroicon::OutlinedTrash)
                    ->requiresConfirmation()->color('danger')
                    ->modalDescription('保留当前版和最近 4 个其他版本。锁定与排队中的目标不受影响。候选版本先隔离 24 小时，过期后才回收。私有原件保持不变。')
                    ->action(fn () => $this->submit('prune')),
            ])->label('版本管理')->button()->color('gray')->icon(Heroicon::OutlinedArchiveBox),
            $this->targetAction('rollback', '回滚前台', Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')->modalDescription('仅切换静态页面，不会覆盖数据库。下一次发布会使用当前后台数据。'),
            Action::make('publish')->label('重新发布')->icon(Heroicon::OutlinedCloudArrowUp)
                ->action(function (Publisher $publisher) {
                    $publisher->request();
                    $publisher->tick();
                    Notification::make()->title('已加入发布队列')->success()->send();
                }),
        ];
    }

    private function targetAction(string $name, string $label, Heroicon $icon): Action
    {
        return Action::make($name)->label($label)->icon($icon)
            ->disabled(fn () => !app(ReleasePolicy::class)->allowedTargets($name))
            ->schema([Select::make('target')->label('目标版本')->required()->searchable()
                ->options(fn () => app(ReleasePolicy::class)->allowedTargets($name))])
            ->action(fn (array $data) => $this->submit($name, $data['target']));
    }

    private function submit(string $operation, ?string $target = null): void
    {
        try {
            app(Publisher::class)->manage($operation, $target);
            Notification::make()->title('版本操作已排队')->success()->send();
        } catch (HttpException $e) {
            if (!in_array($e->getStatusCode(), [409, 422], true)) {
                throw $e;
            }
            Notification::make()->title('目标版本已失效或还有任务在执行，请刷新后再试')->warning()->send();
        }
    }
}
