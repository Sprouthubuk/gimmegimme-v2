<?php

namespace App\Filament\Resources\WinnerPhotos\Pages;

use App\Filament\Resources\WinnerPhotos\WinnerPhotoResource;
use App\Models\AdminAction;
use App\Support\WinnerPhotos;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateWinnerPhoto extends CreateRecord
{
    protected static string $resource = WinnerPhotoResource::class;

    /** Everything about the win comes from the win itself; the photo is re-encoded before it goes public. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $win = WinnerPhotos::resolve((string) ($data['win'] ?? ''));
        if (! $win) {
            throw ValidationException::withMessages(['data.win' => 'Pick a real win from the list.']);
        }
        try {
            $pic = WinnerPhotos::process((string) $data['upload']);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['data.upload' => $e->getMessage()]);
        }
        unset($data['win'], $data['upload']);
        $win['display_name'] = $data['display_name'] ?: $win['display_name'];
        $win['town'] = $data['town'] ?? $win['town'];

        return [...$data, ...$win, ...$pic, 'consent_given' => true, 'consent_recorded_by' => auth()->id(), 'consent_at' => now()];
    }

    protected function afterCreate(): void
    {
        AdminAction::record(auth()->user(), 'winner_photo.added', (string) $this->record->id, $this->record->consent_note,
            ['win' => $this->record->source.':'.$this->record->source_id, 'published' => $this->record->published]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
