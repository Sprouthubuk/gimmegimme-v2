<?php

namespace App\Filament\Resources\AdventDoors;

use App\Filament\Resources\AdventDoors\Pages\EditAdventDoor;
use App\Filament\Resources\AdventDoors\Pages\ListAdventDoors;
use App\Filament\Support\Money;
use App\Models\AdventDoor;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Advent Calendar doors (docs/advent-calendar.md): what's behind each, how many players opened it and the credit given.
 * A door's reward can't change once anyone has opened it. Switched on in Settings.
 */
class AdventDoorResource extends Resource
{
    protected static ?string $model = AdventDoor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?string $navigationLabel = 'Advent Calendar';

    protected static ?string $modelLabel = 'door';

    protected static ?int $navigationSort = 6;

    protected static string|\UnitEnum|null $navigationGroup = 'Competitions';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->required()->maxLength(60)->helperText('Shown when the door opens, e.g. “Ho Ho Ho!”.'),
            Money::input('reward_pence', 'Ticket credit behind the door')->required()
                ->disabled(fn (?AdventDoor $record) => $record?->opens()->exists())
                ->helperText('Every player gets this. Locked once anyone has opened the door.'),
            TextInput::make('message')->maxLength(200)->columnSpanFull()->helperText('Optional line under the prize, e.g. “Tonight’s live draws are at 8pm!”'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('day')->paginated(false)
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('opens')->withSum('opens', 'reward_pence'))
            ->columns([
                TextColumn::make('day')->formatStateUsing(fn (int $state) => $state.' Dec')->sortable(),
                TextColumn::make('title'),
                TextColumn::make('reward_pence')->label('Credit')->formatStateUsing(fn (int $state) => $state > 0 ? Money::show($state) : 'None'),
                TextColumn::make('opens_count')->label('Opened by'),
                TextColumn::make('opens_sum_reward_pence')->label('Credit given')->formatStateUsing(fn ($state) => Money::show((int) $state)),
                TextColumn::make('message')->limit(40)->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('year')->options(fn () => AdventDoor::query()->distinct()->orderByDesc('year')->pluck('year', 'year')->all())
                    ->default((string) now('Europe/London')->year),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAdventDoors::route('/'), 'edit' => EditAdventDoor::route('/{record}/edit')];
    }
}
