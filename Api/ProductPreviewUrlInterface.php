<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Api;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Store\Api\Data\StoreInterface;

/**
 * Builds the storefront URLs an admin opens to preview a product, one per store view.
 *
 * URLs for all store views are built in one call, so an implementation can look up what it needs once
 * instead of once per store view. Replace the implementation with a di.xml preference when the storefront
 * lives somewhere Magento's own URLs don't describe, such as a headless frontend on another domain.
 *
 * @api
 */
interface ProductPreviewUrlInterface
{
    /**
     * @param ProductInterface $product
     * @param StoreInterface[] $stores keyed by store id
     * @return string[] URL keyed by store id
     */
    public function getUrls(ProductInterface $product, array $stores): array;
}
