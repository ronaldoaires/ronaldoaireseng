<?php

namespace App\Filament\Resources\LicenseTrials\Pages;

use App\Filament\Resources\LicenseTrials\LicenseTrialResource;
use Filament\Resources\Pages\ManageRecords;

class ManageLicenseTrials extends ManageRecords
{
    protected static string $resource = LicenseTrialResource::class;

    // No header actions: trials only come from the spreadsheets.
    protected function getHeaderActions(): array
    {
        return [];
    }
}
