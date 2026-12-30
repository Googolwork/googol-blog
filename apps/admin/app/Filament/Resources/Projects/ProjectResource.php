<?php
namespace App\Filament\Resources\Projects;
use App\Filament\Resources\Support\ContentResourceBase; use App\Filament\Resources\Projects\Pages\ManageProjects; use Filament\Support\Icons\Heroicon;
class ProjectResource extends ContentResourceBase { protected static string|\BackedEnum|null $navigationIcon=Heroicon::OutlinedCodeBracketSquare; protected static ?string $navigationLabel='项目作品'; protected static ?string $modelLabel='项目作品'; protected static ?string $pluralModelLabel='项目作品'; protected static string|\UnitEnum|null $navigationGroup='内容'; public static function contentKind():string{return 'project';} public static function getPages():array{return ['index'=>ManageProjects::route('/')];} }
