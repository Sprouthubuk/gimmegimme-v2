<?php

namespace App\Filament\Resources\WinnerPhotos\Pages;

use App\Filament\Resources\WinnerPhotos\WinnerPhotoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWinnerPhotos extends ListRecords
{
    protected static string $resource = WinnerPhotoResource::class;

    public function getSubheading(): ?string
    {
        return 'Shown on the Winners page and the home page, newest win first, only with the winner’s consent.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add winner photo')];
    }
}
