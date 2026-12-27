<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Model\StoreViewCondition;

use Magento\Catalog\Api\Data\ProductInterface;
use Nfourteen\ViewOnFrontend\Api\StoreViewConditionInterface;

class StoreIsActive implements StoreViewConditionInterface
{
    /**
     * @inheritdoc
     */
    public function failures(ProductInterface $product, array $stores): array
    {
        $failures = [];
        foreach ($stores as $storeId => $store) {
            if (!$store->getIsActive()) {
                $failures[$storeId] = __('Store view disabled');
            }
        }

        return $failures;
    }
}
