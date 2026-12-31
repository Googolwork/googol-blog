<?php

namespace App\Filament\Pages;

use App\Models\MediaAsset;
use App\Models\Setting;
use App\Services\Publisher;
use Filament\Forms\Components\{Repeater, Select, Textarea, TextInput};
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SiteSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;
    protected static ?string $title = '站点设置';
    protected string $view = 'filament.pages.site-settings';
    public array $data = [];

    public function mount(): void
    {
        $this->form->fill(Setting::site());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('站点信息')->columns(2)->schema([
                TextInput::make('title')->label('站点名称')->required()->maxLength(80),
                TextInput::make('author')->label('作者')->required()->maxLength(80),
                Textarea::make('description')->label('站点简介')->rows(2)->required()->maxLength(240)->columnSpanFull(),
                TextInput::make('url')->label('站点地址')->required()->url()->maxLength(200)
                    ->rules(['url:http,https', 'regex:~^https?://[^/?#@]+/?$~iD']),
                TextInput::make('timezone')->label('时区')->required()->rules(['timezone']),
                TextInput::make('postsPerIndex')->label('首页最新文章数')->integer()->minValue(1)->maxValue(20)->required(),
                TextInput::make('footer')->label('页脚短句')->maxLength(120),
            ]),
            Section::make('页面插画')->columns(3)->schema([
                $this->artwork('hero_image', '首页（日间）'),
                $this->artwork('hero_image_dark', '首页（夜间）'),
                $this->artwork('guestbook_image', '留言页'),
            ]),
            Section::make('关于与联系')->schema([
                TextInput::make('contact_email')->label('公开联系邮箱')->email()->maxLength(190),
                Repeater::make('socials')->label('社交链接')->addActionLabel('添加链接')->columns(2)
                    ->defaultItems(0)->schema([
                        TextInput::make('label')->label('名称')->required()->maxLength(40),
                        TextInput::make('url')->label('链接')->url()->rules(['url:https'])->required()->maxLength(500),
                    ]),
                Textarea::make('about')->label('关于我 / Markdown')->rows(12)->maxLength(50000),
            ]),
        ]);
    }

    private function artwork(string $name, string $label): Select
    {
        return Select::make($name)->label($label)->searchable()->placeholder('不设置')
            ->options(fn () => MediaAsset::latest()->pluck('title', 'path')
                ->filter(fn ($title, $path) => preg_match('~^media/[\w-]+\.(?:jpe?g|png|webp|gif)$~D', $path))
                ->all())
            ->rules(['nullable', 'string', 'regex:~^media/[\w-]+\.(?:jpe?g|png|webp|gif)$~D',
                Rule::exists('media_assets', 'path'),
                fn () => static function ($attribute, $value, $fail) {
                    if ($value && !Storage::disk('local')->exists($value)) {
                        $fail('图片文件不存在，请重新选择。');
                    }
                },
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $data['postsPerIndex'] = (int) $data['postsPerIndex'];
        $before = Setting::site();
        \Illuminate\Support\Facades\DB::transaction(function () use ($data, $before) {
            Setting::updateOrCreate(['key' => 'site'], ['value' => array_replace($before, $data)]);
            $withdraw = collect(['hero_image','hero_image_dark','guestbook_image','contact_email','socials'])
                ->contains(fn ($key) => !empty($before[$key]) && $before[$key] !== ($data[$key] ?? null));
            app(Publisher::class)->request(invalidate: true, withdraw: $withdraw);
        });
        Notification::make()->title('已保存并加入发布队列')->success()->send();
    }
}
