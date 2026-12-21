<?php

namespace App\Filament\Resources\HardwareModelResource\Pages;

use App\Filament\Resources\HardwareModelResource;
use App\Filament\Actions\SyncSofaAction;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListHardwareModels extends ListRecords
{
    protected static string $resource = HardwareModelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SyncSofaAction::make(),
            Actions\CreateAction::make(),
        ];
    }
}
