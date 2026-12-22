<?php

namespace App\Filament\Resources\FamilyResource\Pages;

use App\Filament\Pages\AdminBookkeeping;
use App\Filament\Resources\FamilyResource;
use App\Modules\Family\Models\Family;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewFamily extends ViewRecord
{
    protected static string $resource = FamilyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('bookkeeping')
                ->label('代记账')
                ->icon('heroicon-o-pencil-square')
                ->url(fn (Family $record): string => AdminBookkeeping::getUrl(['family_id' => $record->getKey()])),
        ];
    }
}
