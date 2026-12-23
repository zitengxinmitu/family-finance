<?php

namespace App\Filament\Resources\CategoryTemplateResource\Pages;

use App\Filament\Resources\CategoryTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCategoryTemplates extends ListRecords
{
    protected static string $resource = CategoryTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('新建分类模板')
                ->visible(fn (): bool => CategoryTemplateResource::canCreate()),
        ];
    }
}
