<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Block\Adminhtml\Product\Edit\Button;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nfourteen\ViewOnFrontend\Api\ProductPreviewUrlInterface;
use Nfourteen\ViewOnFrontend\Model\PreviewableStoreViews;
use Nfourteen\ViewOnFrontend\Model\StorefrontUrls;
use Nfourteen\ViewOnFrontend\Ui\Component\Control\SplitSecondaryButton;

class ViewOnFrontend implements ButtonProviderInterface
{
    /**
     * Between Magento_Catalog's Back button, at 10, and Add Attribute, at 20.
     */
    private const SORT_ORDER = 15;

    /**
     * @param LocatorInterface $locator
     * @param ProductPreviewUrlInterface $previewUrl
     * @param PreviewableStoreViews $previewableStoreViews
     * @param StorefrontUrls $storefrontUrls
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private LocatorInterface $locator,
        private ProductPreviewUrlInterface $previewUrl,
        private PreviewableStoreViews $previewableStoreViews,
        private StorefrontUrls $storefrontUrls,
        private StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getButtonData()
    {
        $product = $this->locator->getProduct();
        $websites = $product->getId() ? $this->websiteOptions($product) : [];

        return [
            'label' => __('View On Frontend'),
            'class' => 'secondary view-on-frontend',
            'class_name' => SplitSecondaryButton::class,
            'websites' => $websites,
            'empty_reason' => $product->getId()
                ? __('No store view shows this product')
                : __('Save the product first'),
            'sort_order' => self::SORT_ORDER
        ];
    }

    /**
     * @param ProductInterface $product
     * @return array<int, array{label: string, stores: array<int, array{label: string, url?: string, reason?: string}>}>
     */
    private function websiteOptions(ProductInterface $product): array
    {
        $stores = $this->previewableStoreViews->get($product);
        $reasons = $this->previewableStoreViews->reasons($product, $stores);
        $urls = $this->urls($product, array_diff_key($stores, $reasons));

        $websites = [];
        foreach ($stores as $storeId => $store) {
            $websiteId = (int) $store->getWebsiteId();
            $websites[$websiteId]['label'] ??= $this->storeManager->getWebsite($websiteId)->getName();
            $websites[$websiteId]['stores'][] = isset($reasons[$storeId])
                ? ['label' => $store->getName(), 'reason' => (string) $reasons[$storeId]]
                : ['label' => $store->getName(), 'url' => $urls[$storeId]];
        }

        return array_values($websites);
    }

    /**
     * @param ProductInterface $product
     * @param StoreInterface[] $stores keyed by store id
     * @return string[] keyed by store id
     */
    private function urls(ProductInterface $product, array $stores): array
    {
        if (!$stores) {
            return [];
        }

        $urls = array_filter($this->previewUrl->getUrls($product, $stores));

        return array_replace($urls, $this->storefrontUrls->build($product, array_diff_key($stores, $urls)));
    }
}
