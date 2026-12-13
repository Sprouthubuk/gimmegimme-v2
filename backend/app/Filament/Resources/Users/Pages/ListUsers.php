<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\AdminAction;
use App\Support\Csv;
use App\Support\EmailAudience;
use App\Support\PlayerExport;
use Filament\Forms\Components\TextInput;
use App\Support\SmsAudience;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('smsExport')->label('Export SMS List')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->modalHeading('Export SMS List')
                ->modalDescription(fn () => 'Players who ticked SMS marketing and can be texted: '.SmsAudience::query()->count()
                    .'. Anyone self-excluded, on a break, on hold, closed, under 18, staff or admin is left out. The file holds first name, mobile and the date they agreed. Upload it straight to your SMS tool, and delete it when you are done.')
                ->modalSubmitActionLabel('Download')
                ->action(fn () => $this->smsCsv()),
            Action::make('emailExport')->label('Export Email List')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                ->modalHeading('Export Email List')
                ->modalDescription(fn () => 'Players who ticked email marketing and confirmed their email: '.EmailAudience::query()->count()
                    .'. Anyone self-excluded, on a break, on hold, closed, under 18, staff or admin is left out. The file holds first name, email and the date they agreed. Upload it straight to your email tool, and delete it when you are done.')
                ->modalSubmitActionLabel('Download')
                ->action(fn () => $this->emailCsv()),
            Action::make('allExport')->label('Export All Players')->icon(Heroicon::OutlinedTableCells)->color('gray')
                ->modalHeading('Export All Players')
                ->modalDescription(fn () => 'Every account ('.\App\Models\User::query()->count().') with name, email, mobile, date of birth, address, status, '
                    .'marketing choices and balances, for your own records. This is not a marketing list: only text or email the SMS and Email lists. '
                    .'Keep the file somewhere safe and delete it when you no longer need it.')
                ->schema([TextInput::make('reason')->label('Why you need it')->required()->minLength(5)->maxLength(200)])
                ->modalSubmitActionLabel('Download')
                ->action(fn (array $data) => $this->allCsv($data['reason'])),
            CreateAction::make(),
        ];
    }

    public function emailCsv(): StreamedResponse
    {
        $rows = EmailAudience::rows();
        // Counts only: never the players or their addresses.
        AdminAction::record(auth()->user(), 'players.email_exported', null, null, ['players' => count($rows)]);

        return Csv::download('email-list-'.now('Europe/London')->format('Y-m-d').'.csv', ['First Name', 'Email', 'Agreed On (UK time)'], $rows);
    }

    public function allCsv(string $reason): StreamedResponse
    {
        $rows = PlayerExport::rows();
        // Counts and the reason only: never a player or their details.
        AdminAction::record(auth()->user(), 'players.all_exported', null, $reason, ['players' => count($rows)]);

        return Csv::download('all-players-'.now('Europe/London')->format('Y-m-d').'.csv', PlayerExport::HEADER, $rows, phoneColumns: [PlayerExport::MOBILE_COLUMN]);
    }

    public function smsCsv(): StreamedResponse
    {
        ['rows' => $rows, 'skipped' => $skipped] = SmsAudience::rows();
        // Counts only: never the players or their numbers.
        AdminAction::record(auth()->user(), 'players.sms_exported', null, null, ['players' => count($rows), 'skippedInvalidNumbers' => $skipped]);

        return Csv::download('sms-list-'.now('Europe/London')->format('Y-m-d').'.csv', ['First Name', 'Mobile', 'Agreed On (UK time)'], $rows, phoneColumns: [1]);
    }
}
