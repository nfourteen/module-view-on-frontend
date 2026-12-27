<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Unit\Model\StoreViewCondition;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Store\Model\Store;
use Nfourteen\ViewOnFrontend\Model\StoreViewCondition\StoreIsActive;
use PHPUnit\Framework\TestCase;

class StoreIsActiveTest extends TestCase
{
    public function testOnlyInactiveStoreViewsFailUnderTheirOwnKeys(): void
    {
        $stores = [4 => $this->store(true), 5 => $this->store(false), 6 => $this->store(true)];

        $result = (new StoreIsActive())->failures($this->createStub(ProductInterface::class), $stores);

        self::assertSame([5 => 'Store view disabled'], array_map('strval', $result));
    }

    private function store(bool $isActive): Store
    {
        $store = (new \ReflectionClass(Store::class))->newInstanceWithoutConstructor();
        $store->setIsActive($isActive ? 1 : 0);

        return $store;
    }
}
