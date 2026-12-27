<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\Phrase;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nfourteen\ViewOnFrontend\Api\StoreViewConditionInterface;

class PreviewableStoreViews
{
    /**
     * @param StoreManagerInterface $storeManager
     * @param StoreViewConditionInterface[] $conditions
     */
    public function __construct(
        private StoreManagerInterface $storeManager,
        private array $conditions = []
    ) {
    }

    /**
     * @param ProductInterface $product
     * @return StoreInterface[] the store views of the product's websites, keyed by store id
     */
    public function get(ProductInterface $product): array
    {
        $websiteIds = $this->websiteIds($product);
        $stores = [];
        foreach ($this->storeManager->getStores() as $store) {
            if (in_array((int) $store->getWebsiteId(), $websiteIds, true)) {
                $stores[(int) $store->getId()] = $store;
            }
        }

        uasort($stores, fn (StoreInterface $a, StoreInterface $b): int => $this->compare($a, $b));

        return $stores;
    }

    /**
     * @param ProductInterface $product
     * @param StoreInterface[] $stores keyed by store id
     * @return array<int, Phrase> reason keyed by store id, for the store views where the product has no page
     */
    public function reasons(ProductInterface $product, array $stores): array
    {
        $reasons = [];
        foreach ($this->conditions as $condition) {
            $candidates = array_diff_key($stores, $reasons);
            if (!$candidates) {
                break;
            }
            $failures = array_intersect_key($condition->failures($product, $candidates), $candidates);
            foreach ($failures as $storeId => $reason) {
                $reasons[(int) $storeId] = $this->reason($reason);
            }
        }

        return $reasons;
    }

    /**
     * @param Phrase|string $reason
     * @return Phrase
     */
    private function reason(Phrase|string $reason): Phrase
    {
        if ((string) $reason === '') {
            return __('Product page unavailable');
        }

        return $reason instanceof Phrase ? $reason : __($reason);
    }

    /**
     * @param ProductInterface $product
     * @return int[]
     */
    private function websiteIds(ProductInterface $product): array
    {
        return $product instanceof Product ? array_map('intval', $product->getWebsiteIds()) : [];
    }

    /**
     * The order Stores > All Stores lists store views in (Magento\Store\Model\ResourceModel\Website\Collection
     * with joinGroupAndStore()): websites by sort order then name, their stores by name, and the store views of
     * each store by sort order then name. Ids break the remaining ties, so equal names never interleave.
     *
     * @param StoreInterface $a
     * @param StoreInterface $b
     * @return int
     */
    private function compare(StoreInterface $a, StoreInterface $b): int
    {
        foreach (array_map(null, $this->sortKey($a), $this->sortKey($b)) as [$left, $right]) {
            $order = is_string($left) ? strcasecmp($left, (string) $right) : $left <=> $right;
            if ($order !== 0) {
                return $order;
            }
        }

        return 0;
    }

    /**
     * @param StoreInterface $store
     * @return array<int, int|string>
     */
    private function sortKey(StoreInterface $store): array
    {
        $website = $this->storeManager->getWebsite($store->getWebsiteId());
        $group = $this->storeManager->getGroup((string) $store->getStoreGroupId());

        return [
            $this->sortOrder($website),
            (string) $website->getName(),
            (int) $website->getId(),
            (string) $group->getName(),
            (int) $group->getId(),
            $this->sortOrder($store),
            (string) $store->getName(),
            (int) $store->getId(),
        ];
    }

    /**
     * The store and website interfaces don't expose sort_order, but their models carry it as data.
     *
     * @param object $scope
     * @return int
     */
    private function sortOrder(object $scope): int
    {
        return $scope instanceof DataObject ? (int) $scope->getData('sort_order') : 0;
    }
}
