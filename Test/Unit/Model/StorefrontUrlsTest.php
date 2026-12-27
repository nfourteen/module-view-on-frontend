<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Unit\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\UrlFactory;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nfourteen\ViewOnFrontend\Model\StorefrontUrls;
use PHPUnit\Framework\TestCase;

class StorefrontUrlsTest extends TestCase
{
    /** @var list<array{scope: string, route: string, params: array<string, mixed>}> */
    private array $calls = [];

    /**
     * In the admin every store view is another store than the current one, so every URL asks for ___store, and
     * Magento's URL builder leaves it out where it isn't needed. A store view that isn't Magento\Store\Model\Store
     * has no https setting StorefrontUrls can read, so it asks for a secure URL.
     */
    public function testEachUrlForAnotherStoreViewAsksForItAndOneThatIsNotAStoreModelIsSecure(): void
    {
        $stores = [4 => $this->store(4, 'headless_de'), 5 => $this->store(5, 'headless_fr')];

        $urls = $this->storefrontUrls(0)->build($this->product(), $stores, [4 => 'stiefel.html']);

        self::assertSame(
            [4 => 'https://headless.example.test/headless_de', 5 => 'https://headless.example.test/headless_fr'],
            $urls
        );
        $options = ['_nosid' => true, '_secure' => true, '_query' => [], '_scope_to_url' => true];
        self::assertSame(
            [
                ['scope' => 'headless_de', 'route' => '', 'params' => $options + ['_direct' => 'stiefel.html']],
                ['scope' => 'headless_fr', 'route' => 'catalog/product/view', 'params' => $options + ['id' => 7]],
            ],
            $this->calls
        );
    }

    /**
     * As in Magento\Catalog\Model\Product\Url, a URL for the current store view doesn't ask for ___store.
     */
    public function testAUrlForTheCurrentStoreViewDoesNotAskForIt(): void
    {
        $stores = [4 => $this->store(4, 'headless_de'), 5 => $this->store(5, 'headless_fr')];

        $this->storefrontUrls(4)->build($this->product(), $stores);

        $options = ['_nosid' => true, '_secure' => true, '_query' => []];
        self::assertSame(
            [
                ['scope' => 'headless_de', 'route' => 'catalog/product/view', 'params' => $options + ['id' => 7]],
                [
                    'scope' => 'headless_fr',
                    'route' => 'catalog/product/view',
                    'params' => $options + ['_scope_to_url' => true, 'id' => 7],
                ],
            ],
            $this->calls
        );
    }

    private function storefrontUrls(int $currentStoreId): StorefrontUrls
    {
        $urlFactory = $this->createStub(UrlFactory::class);
        $urlFactory->method('create')->willReturnCallback(function (): UrlInterface {
            $url = $this->createStub(UrlInterface::class);
            $code = null;
            $url->method('setScope')->willReturnCallback(function ($scope) use ($url, &$code): UrlInterface {
                $code = $scope->getCode();

                return $url;
            });
            $url->method('getUrl')->willReturnCallback(function ($routePath, $params) use (&$code): string {
                $this->calls[] = ['scope' => $code, 'route' => $routePath, 'params' => $params];

                return 'https://headless.example.test/' . $code;
            });

            return $url;
        });
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($this->store($currentStoreId, 'current'));

        return new StorefrontUrls($urlFactory, $storeManager);
    }

    private function product(): ProductInterface
    {
        $product = $this->createStub(ProductInterface::class);
        $product->method('getId')->willReturn(7);

        return $product;
    }

    private function store(int $id, string $code): StoreInterface
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn($id);
        $store->method('getCode')->willReturn($code);

        return $store;
    }
}
