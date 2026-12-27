<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\UrlFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

class StorefrontUrls
{
    /**
     * @param UrlFactory $urlFactory
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private UrlFactory $urlFactory,
        private StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param ProductInterface $product
     * @param StoreInterface[] $stores keyed by store id
     * @param array<int,string> $requestPaths keyed by store id; a store view without one gets the product route
     * @return array<int, string> keyed by store id
     */
    public function build(ProductInterface $product, array $stores, array $requestPaths = []): array
    {
        $currentStoreId = (int) $this->storeManager->getStore()->getId();

        $urls = [];
        foreach ($stores as $storeId => $store) {
            $urls[(int) $storeId] = $this->buildUrl(
                $product,
                $store,
                $requestPaths[(int) $storeId] ?? null,
                (int) $store->getId() !== $currentStoreId
            );
        }

        return $urls;
    }

    /**
     * Magento\Framework\Url keeps the scope, URL type and route parameters of its last URL on its own
     * RouteParamsResolver, so each URL gets a new builder and starts from none of them. Query parameters live on
     * the QueryParamsResolver that every builder shares, and only a set `_query` clears what other code left
     * there. Without `_secure` the builder follows the admin request's scheme.
     *
     * As Magento\Catalog\Model\Product\Url does, a URL for a store view other than the current one, which in the
     * admin is every store view, asks for `___store`. Magento\Store\Url\Plugin\RouteParamsResolver leaves it out
     * when store codes are in URLs or the install has one store view.
     *
     * @param ProductInterface $product
     * @param StoreInterface $store
     * @param string|null $requestPath
     * @param bool $isOtherStore
     * @return string
     */
    private function buildUrl(
        ProductInterface $product,
        StoreInterface $store,
        ?string $requestPath,
        bool $isOtherStore
    ): string {
        $params = [
            '_nosid' => true,
            '_secure' => $this->isSecure($store),
            '_query' => [],
        ];
        if ($isOtherStore) {
            $params['_scope_to_url'] = true;
        }

        if ($requestPath !== null) {
            $routePath = '';
            $params['_direct'] = $requestPath;
        } else {
            $routePath = 'catalog/product/view';
            $params['id'] = (int) $product->getId();
        }

        return $this->urlFactory->create()->setScope($store)->getUrl($routePath, $params);
    }

    /**
     * @param StoreInterface $store
     * @return bool
     */
    private function isSecure(StoreInterface $store): bool
    {
        return $store instanceof Store ? $store->isFrontUrlSecure() : true;
    }
}
