<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProductGroupResource\Pages;

use App\Filament\Resources\ProductGroupResource;
use App\Models\ProductGroup;
use Filament\Resources\Pages\CreateRecord;

class CreateProductGroup extends CreateRecord
{
    protected static string $resource = ProductGroupResource::class;

    protected function afterCreate(): void
    {
        /** @var array<string, mixed> $state */
        $state = $this->form->getRawState();

        $this->record->syncProductsInOrder((array) ($state['product_ids'] ?? []));

        ProductGroup::flushSidebarCache();
    }
}
