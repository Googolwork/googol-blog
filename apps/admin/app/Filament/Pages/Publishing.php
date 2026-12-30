<?php
namespace App\Filament\Pages;
use App\Models\Publication; use App\Services\Publisher; use Filament\Actions\Action; use Filament\Pages\Page;
class Publishing extends Page {
    protected static string|\BackedEnum|null $navigationIcon=\Filament\Support\Icons\Heroicon::OutlinedCloudArrowUp;
    protected static ?string $title='发布中心';
    protected string $view='filament.pages.publishing';
    protected function getHeaderActions():array {
        return [Action::make('publish')->label('重新发布')->action(function(){app(Publisher::class)->request();app(Publisher::class)->tick();}),
            Action::make('rollback')->label('回滚到选定版本')->color('danger')->requiresConfirmation()->form([
                \Filament\Forms\Components\Select::make('target')->label('历史版本')->options(fn()=>Publication::where('status','published')->whereNotNull('release_id')->latest()->limit(50)->pluck('release_id','release_id'))->required()->searchable(),
            ])->action(function(array $data){app(Publisher::class)->rollback($data['target']);})];
    }
    public function records(){return Publication::latest()->limit(50)->get();}
}
