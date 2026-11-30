<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Support\Money;
use App\Models\AdminAction;
use App\Models\Competition;
use App\Models\Order;
use App\Models\OrderLine;
use App\Services\Orders;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Orders are read-only here: money moves only through the order services. */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'Players & Money';

    public static function getNavigationBadge(): ?string
    {
        $n = Order::query()->where('needs_attention', true)->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['lines.competition:id,title']))
            ->columns([
                TextColumn::make('number')->searchable()->copyable(),
                TextColumn::make('user.email')->label('Player')->searchable(),
                TextColumn::make('order_type')->label('Type')->badge(),
                TextColumn::make('status')->badge()->color(fn (string $state) => ['paid' => 'success', 'pending_payment' => 'warning', 'created' => 'warning', 'refunded' => 'info'][$state] ?? 'gray'),
                TextColumn::make('entries')->label('Entries')
                    ->state(fn (Order $o) => self::entryLines($o))
                    ->listWithLineBreaks()->wrap()->placeholder('—'),
                TextColumn::make('total_pence')->label('Total')->formatStateUsing(fn ($state) => Money::show($state)),
                TextColumn::make('card_pence')->label('Card')->formatStateUsing(fn ($state) => Money::show($state)),
                TextColumn::make('wallet_pence')->label('Wallet')->formatStateUsing(fn ($state) => Money::show($state)),
                TextColumn::make('card_type')->placeholder('—'),
                IconColumn::make('needs_attention')->boolean()->label('Attention'),
                TextColumn::make('attention_reason')->wrap()->limit(80)->toggleable(),
                TextColumn::make('created_at')->dateTime('j M Y, H:i', 'Europe/London')->sortable(),
            ])
            ->filters([
                Filter::make('needs_attention')->label('Needs attention')->query(fn (Builder $q) => $q->where('needs_attention', true))->default(),
                SelectFilter::make('competition')->label('Competition')->searchable()
                    ->options(fn () => Competition::query()->orderByDesc('created_at')->pluck('title', 'id')->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereHas('lines', fn (Builder $l) => $l->where('competition_id', $data['value']))
                        : $query),
                SelectFilter::make('status')->options(array_combine($s = ['created', 'pending_payment', 'paid', 'failed', 'cancelled', 'expired', 'refunded'], $s)),
            ])
            ->recordActions([
                Action::make('entries')->label('Tickets')->icon(Heroicon::OutlinedTicket)->color('gray')
                    ->visible(fn (Order $o) => $o->lines->isNotEmpty())
                    ->modalHeading(fn (Order $o) => 'Tickets in '.$o->number)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Order $o) => view('filament.orders.entries', ['rows' => self::entryDetails($o)])),
                Action::make('check')->label('Check with Cashflows')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (Order $o) => $o->gateway_ref && $o->status !== 'paid')
                    ->action(function (Order $o) {
                        $o = app(Orders::class)->syncWithGateway($o);
                        Notification::make()->title('Order is '.$o->status)->send();
                    }),
                Action::make('resolve')->label('Mark handled')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (Order $o) => $o->needs_attention)
                    ->schema([Textarea::make('reason')->label('What was done')->required()->maxLength(300)])
                    ->action(function (Order $o, array $data) {
                        $o->forceFill(['needs_attention' => false])->save();
                        AdminAction::record(auth()->user(), 'order.attention_handled', $o->number, $data['reason'], ['was' => $o->attention_reason]);
                        Notification::make()->success()->title('Marked handled')->send();
                    }),
            ]);
    }

    /** One short line per competition in the order, e.g. "£200 Cash × 20 (5 free)". */
    public static function entryLines(Order $o): array
    {
        if ($o->isDeposit()) {
            return ['Wallet top-up'];
        }

        return $o->lines->map(function (OrderLine $l) use ($o) {
            $extra = (int) $l->free_quantity + (int) $l->bonus_quantity;
            $title = $l->competition?->title ?? 'Removed competition';
            $line = $title.' × '.$l->quantity.($extra > 0 ? ' ('.$extra.' free)' : '');
            $issued = is_array($l->tickets) ? count($l->tickets) : 0;
            if ($o->status === 'paid' && $issued < $l->quantity) {
                $line .= ' · '.$issued.' issued';
            }

            return $line;
        })->all();
    }

    /** What the ticket modal shows: each line with how it was made up and its ticket numbers. */
    public static function entryDetails(Order $o): array
    {
        return $o->lines->map(fn (OrderLine $l) => [
            'title' => $l->competition?->title ?? 'Removed competition',
            'quantity' => (int) $l->quantity,
            'paid' => (int) ($l->paid_quantity ?? $l->quantity),
            'free' => (int) $l->free_quantity,
            'bonus' => (int) $l->bonus_quantity,
            'bundle' => $l->bundle_label,
            'source' => $l->source,
            'price' => Money::show((int) $l->line_pence),
            'tickets' => is_array($l->tickets) ? array_values($l->tickets) : [],
        ])->all();
    }

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/')];
    }
}
