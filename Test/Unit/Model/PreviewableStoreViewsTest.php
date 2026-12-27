<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Unit\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use Nfourteen\ViewOnFrontend\Api\StoreViewConditionInterface;
use Nfourteen\ViewOnFrontend\Model\PreviewableStoreViews;
use PHPUnit\Framework\TestCase;

class PreviewableStoreViewsTest extends TestCase
{
    /** @var Website[] */
    private array $websites = [];

    /** @var Group[] */
    private array $groups = [];

    /** @var Store[] */
    private array $stores = [];

    public function testAFailingStoreViewGetsTheReasonOfTheFirstConditionItFails(): void
    {
        $this->addWebsite(1, 0);
        $this->addStore(1, 1);
        $this->addStore(2, 1);
        $this->addStore(3, 1);
        $service = $this->createService([
            $this->condition('First', fn (StoreInterface $store) => (int) $store->getId() !== 2),
            $this->condition('Second', fn (StoreInterface $store) => (int) $store->getId() === 1),
        ]);
        $product = $this->createProduct([1]);

        $reasons = $service->reasons($product, $service->get($product));

        self::assertSame([2 => 'First', 3 => 'Second'], array_map('strval', $reasons));
    }

    public function testAnEmptyReasonBecomesTheDefaultOne(): void
    {
        $this->addWebsite(1, 0);
        $this->addStore(1, 1);
        $service = $this->createService([$this->condition('', fn () => false)]);
        $product = $this->createProduct([1]);

        $reasons = $service->reasons($product, $service->get($product));

        self::assertSame([1 => 'Product page unavailable'], array_map('strval', $reasons));
    }

    public function testAStoreViewAConditionWasNotGivenIsIgnored(): void
    {
        $this->addWebsite(1, 0);
        $this->addStore(1, 1);
        $condition = $this->createStub(StoreViewConditionInterface::class);
        $condition->method('failures')->willReturn([99 => 'Stray']);
        $service = $this->createService([$condition]);
        $product = $this->createProduct([1]);

        self::assertSame([], $service->reasons($product, $service->get($product)));
    }

    public function testARuleReceivesEveryRemainingStoreViewInOneCall(): void
    {
        $this->addWebsite(1, 0);
        $this->addStore(1, 1);
        $this->addStore(2, 1);
        $this->addStore(3, 1);
        $calls = [];
        $rule = function (string $name, callable $passes) use (&$calls): StoreViewConditionInterface {
            $rule = $this->createStub(StoreViewConditionInterface::class);
            $rule->method('failures')->willReturnCallback(
                function (ProductInterface $product, array $stores) use ($name, $passes, &$calls): array {
                    $calls[] = [$name, array_keys($stores)];
                    return array_map(fn () => 'Failed', array_filter($stores, fn ($store) => !$passes($store)));
                }
            );
            return $rule;
        };

        $service = $this->createService([
            $rule('first', fn (StoreInterface $store) => (int) $store->getId() !== 2),
            $rule('second', fn () => false),
            $rule('third', fn () => true),
        ]);
        $product = $this->createProduct([1]);
        $service->reasons($product, $service->get($product));

        self::assertSame([['first', [1, 2, 3]], ['second', [1, 3]]], $calls);
    }

    public function testEveryStoreViewOfTheProductsWebsitesIsListed(): void
    {
        $this->addWebsite(1, 0);
        $this->addWebsite(2, 0);
        $this->addStore(1, 1);
        $this->addStore(2, 1);
        $this->addStore(3, 2);

        self::assertSame([1, 2], array_keys($this->createService([])->get($this->createProduct([1]))));
    }

    public function testStoreViewsFollowWebsiteThenStoreViewSortOrderThenId(): void
    {
        $this->addWebsite(1, 20);
        $this->addWebsite(2, 10);
        $this->addWebsite(3, 10);
        $this->addStore(8, 3, sortOrder: 0);
        $this->addStore(1, 1, sortOrder: 0);
        $this->addStore(7, 3, sortOrder: 0);
        $this->addStore(4, 2, sortOrder: 5);
        $this->addStore(5, 2, sortOrder: 1);

        $result = $this->createService([])->get($this->createProduct([1, 2, 3]));

        self::assertSame([5, 4, 7, 8, 1], array_keys($result));
    }

    public function testStoreViewsFollowTheAllStoresGridByNameWhereSortOrdersTie(): void
    {
        $this->addWebsite(1, 0, 'main website');
        $this->addWebsite(2, 0, 'Austria');
        $this->addGroup(20, 'Vienna');
        $this->addGroup(21, 'Graz');
        $this->addStore(1, 1, name: 'Default Store View');
        $this->addStore(2, 2, name: 'German', groupId: 20);
        $this->addStore(3, 2, name: 'English', groupId: 20);
        $this->addStore(4, 2, name: 'German', groupId: 21);
        $this->addStore(5, 2, sortOrder: -1, name: 'Zulu', groupId: 21);

        $result = $this->createService([])->get($this->createProduct([1, 2]));

        // Austria before "main website" whatever the case, Graz before Vienna, and in each store the sort order
        // before the name.
        self::assertSame([5, 4, 3, 2, 1], array_keys($result));
    }

    /**
     * @param StoreViewConditionInterface[] $conditions
     */
    private function createService(array $conditions): PreviewableStoreViews
    {
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturnCallback(fn () => $this->stores);
        $storeManager->method('getWebsite')->willReturnCallback(fn ($id) => $this->websites[(int) $id]);
        $storeManager->method('getGroup')->willReturnCallback(fn ($id) => $this->groups[(int) $id]);

        return new PreviewableStoreViews($storeManager, $conditions);
    }

    private function condition(string $reason, callable $isSatisfiedBy): StoreViewConditionInterface
    {
        $condition = $this->createStub(StoreViewConditionInterface::class);
        $condition->method('failures')->willReturnCallback(
            fn (ProductInterface $product, array $stores) => array_map(
                fn () => $reason,
                array_filter($stores, fn (StoreInterface $store) => !$isSatisfiedBy($store))
            )
        );

        return $condition;
    }

    /**
     * @param int[] $websiteIds
     */
    private function createProduct(array $websiteIds): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getWebsiteIds')->willReturn($websiteIds);

        return $product;
    }

    private function addWebsite(int $id, int $sortOrder, string $name = ''): void
    {
        $website = (new \ReflectionClass(Website::class))->newInstanceWithoutConstructor();
        $website->setData('website_id', $id);
        $website->setId($id);
        $website->setName($name);
        $website->setData('sort_order', $sortOrder);
        $this->websites[$id] = $website;
        // Each website gets a store of its own unless a test adds more.
        $this->addGroup($id, '');
    }

    private function addGroup(int $id, string $name): void
    {
        $group = (new \ReflectionClass(Group::class))->newInstanceWithoutConstructor();
        $group->setData('group_id', $id);
        $group->setId($id);
        $group->setName($name);
        $this->groups[$id] = $group;
    }

    private function addStore(
        int $id,
        int $websiteId,
        int $sortOrder = 0,
        string $name = '',
        ?int $groupId = null
    ): void {
        $store = (new \ReflectionClass(Store::class))->newInstanceWithoutConstructor();
        $store->setData(Store::STORE_ID, $id);
        $store->setWebsiteId($websiteId);
        $store->setStoreGroupId($groupId ?? $websiteId);
        $store->setName($name);
        $store->setData('sort_order', $sortOrder);
        $this->stores[$id] = $store;
    }
}
