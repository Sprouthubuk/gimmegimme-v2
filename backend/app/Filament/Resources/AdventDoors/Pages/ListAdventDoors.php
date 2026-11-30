<?php

namespace App\Filament\Resources\AdventDoors\Pages;

use App\Filament\Resources\AdventDoors\AdventDoorResource;
use App\Services\Advent;
use Filament\Resources\Pages\ListRecords;

class ListAdventDoors extends ListRecords
{
    protected static string $resource = AdventDoorResource::class;

    public function getSubheading(): ?string
    {
        return Advent::on() ? 'On: signed-in players can open today’s door (1–24 Dec, UK time).' : 'Off: switch it on in Settings → Advent Calendar.';
    }
}
