<?php

namespace App\Filament\Resources\Articles;

use App\Filament\Resources\Support\ContentResourceBase;
use App\Filament\Resources\Articles\Pages\ManageArticles;
use Filament\Support\Icons\Heroicon;

class ArticleResource extends ContentResourceBase
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;
    protected static ?string $navigationLabel = '文章';
    protected static ?string $modelLabel = '文章';
    protected static ?string $pluralModelLabel = '文章';
    protected static string|\UnitEnum|null $navigationGroup = '内容';

    public static function contentKind(): string { return 'article'; }
    public static function getPages(): array { return ['index'=>ManageArticles::route('/')]; }
}
