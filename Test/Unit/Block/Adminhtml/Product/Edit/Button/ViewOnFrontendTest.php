<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Unit\Block\Adminhtml\Product\Edit\Button;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Phrase;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use Nfourteen\ViewOnFrontend\Api\ProductPreviewUrlInterface;
use Nfourteen\ViewOnFrontend\Block\Adminhtml\Product\Edit\Button\ViewOnFrontend;
use Nfourteen\ViewOnFrontend\Model\PreviewableStoreViews;
use Nfourteen\ViewOnFrontend\Model\StorefrontUrls;
use Nfourteen\ViewOnFrontend\Ui\Component\Control\SplitSecondaryButton;
use PHPUnit\Framework\TestCase;

class ViewOnFrontendTest extends TestCase
{
    private const PRODUCT_ID = 7;

    /** @var Website[] */
    private array $websites = [];

    /** @var Store[] */
    private array $stores = [];

    /** @var array<int, string> reason keyed by store id */
    private array $reasons = [];

    public function testAProductInNoStoreViewListsNothingAndSaysWhy(): void
    {
        $this->assertEmptyList('No store view shows this product', $this->createBlock()->getButtonData());
    }

    public function testWhenEveryStoreViewIsDisabledEachIsListedWithItsReason(): void
    {
        $this->addWebsite(1, 'United States');
        $this->addStore(1, 1, 'English');
        $this->reasons = [1 => 'Product disabled'];

        self::assertSame(
            [['label' => 'United States', 'stores' => [['label' => 'English', 'reason' => 'Product disabled']]]],
            $this->createBlock()->getButtonData()['websites']
        );
    }

    public function testWhenNoStoreViewCanHaveALinkNoUrlIsBuilt(): void
    {
        $this->addWebsite(1, 'United States');
        $this->addStore(1, 1, 'English');
        $this->reasons = [1 => 'Store view disabled'];
        $previewUrl = $this->createMock(ProductPreviewUrlInterface::class);
        $previewUrl->expects(self::never())->method('getUrls');

        $this->createBlock($previewUrl)->getButtonData();
    }

    public function testAProductNotSavedYetListsNothingEvenWhereItsWebsitesHaveStoreViews(): void
    {
        $this->addWebsite(1, 'United States');
        $this->addStore(1, 1, 'English');

        $this->assertEmptyList('Save the product first', $this->createBlock(productId: null)->getButtonData());
    }

    public function testAMultiStoreViewProductGetsASplitButtonGroupedByWebsite(): void
    {
        $this->addWebsite(1, 'United States');
        $this->addWebsite(3, 'Switzerland');
        $this->addStore(1, 1, 'English');
        $this->addStore(2, 1, 'Spanish');
        $this->addStore(7, 3, 'German');
        $this->addStore(8, 3, 'French');

        $buttonData = $this->createBlock()->getButtonData();

        self::assertSame(SplitSecondaryButton::class, $buttonData['class_name']);
        self::assertSame('secondary view-on-frontend', $buttonData['class']);
        self::assertSame(15, $buttonData['sort_order']);
        self::assertSame(
            [
                [
                    'label' => 'United States',
                    'stores' => [
                        ['label' => 'English', 'url' => $this->previewUrl(1)],
                        ['label' => 'Spanish', 'url' => $this->previewUrl(2)],
                    ],
                ],
                [
                    'label' => 'Switzerland',
                    'stores' => [
                        ['label' => 'German', 'url' => $this->previewUrl(7)],
                        ['label' => 'French', 'url' => $this->previewUrl(8)],
                    ],
                ],
            ],
            $buttonData['websites']
        );
    }

    public function testAStoreViewTheLinkServiceHasNoUrlForGetsTheProductRoute(): void
    {
        $this->addWebsite(1, 'United States');
        $this->addWebsite(3, 'Switzerland');
        $this->addStore(1, 1, 'English');
        $this->addStore(2, 1, 'Spanish');
        $this->addStore(7, 3, 'German');

        $buttonData = $this->createBlock($this->serviceReturning([
            1 => $this->previewUrl(1),
            2 => $this->previewUrl(2),
        ]))->getButtonData();

        self::assertSame(
            [
                [
                    'label' => 'United States',
                    'stores' => [
                        ['label' => 'English', 'url' => $this->previewUrl(1)],
                        ['label' => 'Spanish', 'url' => $this->previewUrl(2)],
                    ],
                ],
                [
                    'label' => 'Switzerland',
                    'stores' => [
                        ['label' => 'German', 'url' => $this->productRoute(7)],
                    ],
                ],
            ],
            $buttonData['websites']
        );
    }

    public function testADisabledStoreViewIsListedWithItsReasonAndNoLink(): void
    {
        $this->addWebsite(1, 'United States');
        $this->addStore(1, 1, 'English');
        $this->addStore(2, 1, 'Spanish');
        $this->reasons = [1 => 'Product not visible'];

        $buttonData = $this->createBlock()->getButtonData();

        self::assertSame(SplitSecondaryButton::class, $buttonData['class_name']);
        self::assertSame(
            [
                [
                    'label' => 'United States',
                    'stores' => [
                        ['label' => 'English', 'reason' => 'Product not visible'],
                        ['label' => 'Spanish', 'url' => $this->previewUrl(2)],
                    ],
                ],
            ],
            $buttonData['websites']
        );
    }

    public function testAnEmptyUrlFromTheLinkServiceGetsTheProductRoute(): void
    {
        $this->addWebsite(1, 'United States');
        $this->addStore(1, 1, 'English');
        $this->addStore(2, 1, 'Spanish');

        $buttonData = $this->createBlock($this->serviceReturning([
            1 => '',
            2 => $this->previewUrl(2),
        ]))->getButtonData();

        self::assertSame($this->productRoute(1), $buttonData['websites'][0]['stores'][0]['url']);
    }

    public function testWhenTheLinkServiceHasNoUrlsEveryStoreViewGetsTheProductRoute(): void
    {
        $this->addWebsite(1, 'United States');
        $this->addStore(1, 1, 'English');

        $buttonData = $this->createBlock($this->serviceReturning([]))->getButtonData();

        self::assertSame($this->productRoute(1), $buttonData['websites'][0]['stores'][0]['url']);
    }

    /**
     * @param array<string, mixed> $buttonData
     */
    private function assertEmptyList(string $reason, array $buttonData): void
    {
        self::assertSame(SplitSecondaryButton::class, $buttonData['class_name']);
        self::assertSame([], $buttonData['websites']);
        self::assertSame($reason, (string) $buttonData['empty_reason']);
    }

    /**
     * @param string[] $urls URL keyed by store id
     */
    private function serviceReturning(array $urls): ProductPreviewUrlInterface
    {
        $previewUrl = $this->createStub(ProductPreviewUrlInterface::class);
        $previewUrl->method('getUrls')->willReturn($urls);

        return $previewUrl;
    }

    private function createBlock(
        ?ProductPreviewUrlInterface $previewUrl = null,
        ?int $productId = self::PRODUCT_ID
    ): ViewOnFrontend {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($productId);
        $locator = $this->createStub(LocatorInterface::class);
        $locator->method('getProduct')->willReturn($product);

        if ($previewUrl === null) {
            $previewUrl = $this->createStub(ProductPreviewUrlInterface::class);
            $previewUrl->method('getUrls')->willReturnCallback(
                fn (ProductInterface $product, array $stores) => array_map(
                    fn (StoreInterface $store) => $this->previewUrl((int) $store->getId()),
                    $stores
                )
            );
        }

        $previewableStoreViews = $this->createStub(PreviewableStoreViews::class);
        $previewableStoreViews->method('get')->willReturnCallback(fn () => $this->stores);
        $previewableStoreViews->method('reasons')->willReturnCallback(
            fn () => array_map(fn (string $reason) => new Phrase($reason), $this->reasons)
        );

        $storefrontUrls = $this->createStub(StorefrontUrls::class);
        $storefrontUrls->method('build')->willReturnCallback(
            fn (ProductInterface $product, array $stores) => array_map(
                fn (StoreInterface $store) => $this->productRoute((int) $store->getId()),
                $stores
            )
        );

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsite')->willReturnCallback(fn ($id) => $this->websites[(int) $id]);

        return new ViewOnFrontend(
            $locator,
            $previewUrl,
            $previewableStoreViews,
            $storefrontUrls,
            $storeManager
        );
    }

    private function previewUrl(int $storeId): string
    {
        return sprintf('https://store-%d.example.test/silk-boots.html', $storeId);
    }

    private function productRoute(int $storeId): string
    {
        return sprintf('https://store-%d.example.test/catalog/product/view/id/%d/', $storeId, self::PRODUCT_ID);
    }

    private function addWebsite(int $id, string $name): void
    {
        $website = (new \ReflectionClass(Website::class))->newInstanceWithoutConstructor();
        $website->setData('website_id', $id);
        $website->setId($id);
        $website->setName($name);
        $this->websites[$id] = $website;
    }

    private function addStore(int $id, int $websiteId, string $name): void
    {
        $this->stores[$id] = $this->createStore($id, $websiteId, $name);
    }

    private function createStore(int $id, int $websiteId, string $name): Store
    {
        $store = (new \ReflectionClass(Store::class))->newInstanceWithoutConstructor();
        $store->setData(Store::STORE_ID, $id);
        $store->setWebsiteId($websiteId);
        $store->setName($name);

        return $store;
    }
}
