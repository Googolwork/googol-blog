<?php
namespace App\Filament\Resources\Videos;
use App\Filament\Resources\Support\ContentResourceBase; use App\Filament\Resources\Videos\Pages\ManageVideos; use Filament\Support\Icons\Heroicon;
class VideoResource extends ContentResourceBase { protected static string|\BackedEnum|null $navigationIcon=Heroicon::OutlinedVideoCamera; protected static ?string $navigationLabel='视频'; protected static ?string $modelLabel='视频'; protected static ?string $pluralModelLabel='视频'; protected static string|\UnitEnum|null $navigationGroup='媒体'; public static function contentKind():string{return 'video';} public static function getPages():array{return ['index'=>ManageVideos::route('/')];} }
