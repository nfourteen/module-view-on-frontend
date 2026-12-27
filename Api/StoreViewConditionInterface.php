<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Api;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\Phrase;
use Magento\Store\Api\Data\StoreInterface;

/**
 * One rule a store view must pass before the button links to the product there. Add one to the "conditions"
 * argument of Nfourteen\ViewOnFrontend\Model\PreviewableStoreViews in di.xml; the first to fail a store view
 * gives the reason the admin sees.
 *
 * @api
 */
interface StoreViewConditionInterface
{
    /**
     * The store views, of those given, where the product has no page, each with the reason an admin sees. An
     * empty reason shows a default one. Every store view is given at once, so an implementation can answer with
     * a fixed number of queries.
     *
     * @param ProductInterface $product
     * @param StoreInterface[] $stores keyed by store id
     * @return array<int, Phrase|string> reason keyed by store id
     */
    public function failures(ProductInterface $product, array $stores): array;
}
