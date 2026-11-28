<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\ProductGroup;

class ProductGroupObserver
{
    public function created(ProductGroup $group): void
    {
        ProductGroup::flushSidebarCache();
    }

    public function updated(ProductGroup $group): void
    {
        ProductGroup::flushSidebarCache();
    }

    public function deleted(ProductGroup $group): void
    {
        ProductGroup::flushSidebarCache();
    }
}
