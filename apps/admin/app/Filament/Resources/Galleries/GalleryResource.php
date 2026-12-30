<?php
namespace App\Filament\Resources\Galleries;
use App\Filament\Resources\Support\ContentResourceBase; use App\Filament\Resources\Galleries\Pages\ManageGalleries; use Filament\Support\Icons\Heroicon;
class GalleryResource extends ContentResourceBase { protected static string|\BackedEnum|null $navigationIcon=Heroicon::OutlinedPhoto; protected static ?string $navigationLabel='相册'; protected static ?string $modelLabel='相册'; protected static ?string $pluralModelLabel='相册'; protected static string|\UnitEnum|null $navigationGroup='媒体'; public static function contentKind():string{return 'gallery';} public static function getPages():array{return ['index'=>ManageGalleries::route('/')];} }
