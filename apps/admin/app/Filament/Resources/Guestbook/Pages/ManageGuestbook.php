<?php
namespace App\Filament\Resources\Guestbook\Pages;
use App\Filament\Resources\Guestbook\GuestbookResource; use Filament\Actions\CreateAction; use Filament\Resources\Pages\ManageRecords;
class ManageGuestbook extends ManageRecords { protected static string $resource=GuestbookResource::class; protected function getHeaderActions():array{return [CreateAction::make()];} }
