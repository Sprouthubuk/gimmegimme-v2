<?php

namespace App\Filament\Resources\WinnerPhotos\Pages;

use App\Filament\Resources\WinnerPhotos\WinnerPhotoResource;
use App\Models\AdminAction;
use App\Support\PictureSizes;
use App\Support\WinnerPhotos;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EditWinnerPhoto extends EditRecord
{
    protected static string $resource = WinnerPhotoResource::class;

    private ?string $oldImage = null;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! empty($data['upload'])) {
            try {
                $pic = WinnerPhotos::process((string) $data['upload']);
            } catch (\RuntimeException $e) {
                throw ValidationException::withMessages(['data.upload' => $e->getMessage()]);
            }
            $this->oldImage = $this->record->image;
            $data = [...$data, ...$pic];
        }
        unset($data['upload']);
        if (($data['consent_given'] ?? false) && ! $this->record->consent_given) {
            $data['consent_recorded_by'] = auth()->id();
            $data['consent_at'] = now();
        }

        return $data;
    }

    protected function afterSave(): void
    {
        if ($this->oldImage) {
            Storage::disk('public')->delete(array_merge([$this->oldImage], array_map(fn ($w) => PictureSizes::path($this->oldImage, $w), PictureSizes::WIDTHS)));
        }
        AdminAction::record(auth()->user(), 'winner_photo.edited', (string) $this->record->id, $this->record->consent_note, ['published' => $this->record->published]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
