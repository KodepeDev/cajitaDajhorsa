<?php

namespace App\Filament\App\Resources\IncomeResource\Pages;

use App\Filament\App\Resources\IncomeResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Facades\Filament;

class CreateIncome extends CreateRecord
{
    protected static string $resource = IncomeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['company_id'] = Filament::getTenant()->id;
        $data['user_id'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
