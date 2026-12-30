<?php
namespace App\Filament\Resources\Diaries;
use App\Filament\Resources\Support\ContentResourceBase; use App\Filament\Resources\Diaries\Pages\ManageDiaries; use Filament\Support\Icons\Heroicon;
class DiaryResource extends ContentResourceBase { protected static string|\BackedEnum|null $navigationIcon=Heroicon::OutlinedBookOpen; protected static ?string $navigationLabel='日记'; protected static ?string $modelLabel='日记'; protected static ?string $pluralModelLabel='日记'; protected static string|\UnitEnum|null $navigationGroup='内容'; public static function contentKind():string{return 'diary';} public static function getPages():array{return ['index'=>ManageDiaries::route('/')];} }
