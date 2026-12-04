<?php

namespace App\Filament\Resources\WinnerPhotos;

use App\Filament\Resources\WinnerPhotos\Pages\CreateWinnerPhoto;
use App\Filament\Resources\WinnerPhotos\Pages\EditWinnerPhoto;
use App\Filament\Resources\WinnerPhotos\Pages\ListWinnerPhotos;
use App\Filament\Support\Money;
use App\Models\AdminAction;
use App\Models\WinnerPhoto;
use App\Support\WinnerPhotos;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/**
 * Winner photos (owner, 4 Dec 2026; docs/winner-photos.md): pick a real win, upload the photo, record the winner's
 * consent, publish. Shown on /winners and the home page.
 */
class WinnerPhotoResource extends Resource
{
    protected static ?string $model = WinnerPhoto::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCamera;

    protected static ?string $navigationLabel = 'Winner Photos';

    protected static ?string $modelLabel = 'winner photo';

    protected static ?int $navigationSort = 7;

    protected static string|\UnitEnum|null $navigationGroup = 'Competitions';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('win')->label('Winner')->columnSpanFull()->required()->searchable()->live()
                ->visibleOn('create')
                ->options(fn () => WinnerPhotos::options(null, 30))
                ->getSearchResultsUsing(fn (string $search) => WinnerPhotos::options($search))
                ->getOptionLabelUsing(fn ($value) => WinnerPhotos::label((string) $value))
                ->afterStateUpdated(function ($state, Set $set) {
                    $win = $state ? WinnerPhotos::resolve((string) $state) : null;
                    $set('display_name', $win['display_name'] ?? null);
                    $set('town', $win['town'] ?? null);
                })
                ->helperText('Only real wins: draw and instant winners (once the draw result is published) and winners from the old site. Search by name, prize or competition.'),
            TextInput::make('prize_name')->label('Prize')->disabled()->dehydrated(false)->visibleOn('edit'),
            TextInput::make('competition_title')->label('Competition')->disabled()->dehydrated(false)->visibleOn('edit'),
            FileUpload::make('upload')->label('Photo')->columnSpanFull()->disk('local')->directory('winner-photo-uploads')->visibility('private')
                ->image()->imageEditor()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(15360)
                ->required(fn (string $operation) => $operation === 'create')
                ->helperText(fn (string $operation) => ($operation === 'edit' ? 'Only to replace the photo. ' : '').'JPG, PNG or WebP. Crop or turn it with the editor. Location and camera details are removed before it goes on the site.'),
            TextInput::make('display_name')->label('Name shown')->required()->maxLength(60)->helperText('First name and surname initial unless the winner is happy with more.'),
            TextInput::make('town')->maxLength(60)->helperText('Optional, e.g. “Bristol”.'),
            TextInput::make('caption')->columnSpanFull()->maxLength(200)->helperText('Optional, e.g. “Picking up her new AirPods!”'),
            Checkbox::make('consent_given')->label('The winner agreed to this photo and name being shown on our website and social media')
                ->columnSpanFull()->accepted()->required(),
            TextInput::make('consent_note')->label('How they agreed')->required()->maxLength(200)->columnSpanFull()
                ->helperText('e.g. “Said yes on WhatsApp, 4 Dec” or “Sent us the photo by email”. Kept with the photo.'),
            Toggle::make('published')->label('Show on the site')->default(true),
            TextInput::make('sort')->numeric()->default(0)->helperText('Lower shows first; then newest win first.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->height(56)->square(),
                TextColumn::make('display_name')->label('Name')->description(fn (WinnerPhoto $p) => $p->town)->searchable(),
                TextColumn::make('prize_name')->label('Prize')->description(fn (WinnerPhoto $p) => $p->competition_title)->searchable(),
                TextColumn::make('value_pence')->label('Value')->formatStateUsing(fn (int $state) => $state > 0 ? Money::show($state) : '—'),
                TextColumn::make('won_at')->label('Won')->dateTime('j M Y', 'Europe/London')->sortable(),
                IconColumn::make('consent_given')->label('Consent')->boolean()->tooltip(fn (WinnerPhoto $p) => $p->consent_note),
                ToggleColumn::make('published')->label('Shown')->disabled(fn (WinnerPhoto $p) => ! $p->consent_given)
                    ->afterStateUpdated(fn (WinnerPhoto $p, $state) => AdminAction::record(auth()->user(), $state ? 'winner_photo.shown' : 'winner_photo.hidden', (string) $p->id, null)),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Removes the photo from the site and deletes the file. Use this if the winner asks.')
                    ->after(fn (WinnerPhoto $p) => AdminAction::record(auth()->user(), 'winner_photo.deleted', (string) $p->id, null, ['win' => $p->source.':'.$p->source_id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListWinnerPhotos::route('/'), 'create' => CreateWinnerPhoto::route('/create'), 'edit' => EditWinnerPhoto::route('/{record}/edit')];
    }
}
