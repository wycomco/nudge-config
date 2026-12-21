<?php

namespace App\Filament\Actions;

use App\Services\Sofa\SofaSync;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Sync with SOFA" header action: runs the same sync as the daily schedule.
 */
class SyncSofaAction
{
    public static function make(): Action
    {
        return Action::make('syncSofa')
            ->label('Sync with SOFA')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Sync with SOFA')
            ->modalDescription('Adds and updates macOS versions and hardware models from the SOFA feed. Entries maintained in the panel are not changed, new major versions are added inactive.')
            ->modalSubmitActionLabel('Sync now')
            ->action(function () {
                try {
                    $result = (new SofaSync)->run(force: true);
                } catch (Throwable $e) {
                    Log::error('SOFA sync failed', ['exception' => $e]);

                    Notification::make()
                        ->danger()
                        ->title('SOFA sync failed')
                        ->body(Str::limit($e->getMessage(), 300))
                        ->persistent()
                        ->send();

                    return;
                }

                $details = collect([...$result->changes, ...$result->differences, ...$result->warnings]);

                Notification::make()
                    ->success()
                    ->title('SOFA sync finished')
                    ->body(new HtmlString(collect([e($result->summary())])
                        ->merge($details->take(8)->map(fn ($line) => '• '.e($line)))
                        ->when($details->count() > 8, fn ($lines) => $lines->push('… see the audit log for all changes'))
                        ->implode('<br>')))
                    ->persistent($details->isNotEmpty())
                    ->send();
            });
    }
}
