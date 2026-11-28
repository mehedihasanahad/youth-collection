<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProductGroupResource\Pages;

use App\Filament\Resources\ProductGroupResource;
use App\Models\ProductGroup;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditProductGroup extends EditRecord
{
    protected static string $resource = ProductGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }

    protected function afterSave(): void
    {
        /** @var array<string, mixed> $state */
        $state = $this->form->getRawState();

        $this->record->syncProductsInOrder((array) ($state['product_ids'] ?? []));

        ProductGroup::flushSidebarCache();
    }
}
