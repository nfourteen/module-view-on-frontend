<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Integration\Block\Adminhtml\Product\Edit\Button;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Test\Fixture\Group as GroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Nfourteen\ViewOnFrontend\Block\Adminhtml\Product\Edit\Button\ViewOnFrontend;
use PHPUnit\Framework\TestCase;

#[
    AppArea('adminhtml'),
    AppIsolation(true),
    DbIsolation(false),
]
class ViewOnFrontendQueryCountTest extends TestCase
{
    #[
        DataFixture(WebsiteFixture::class, as: 'small'),
        DataFixture(GroupFixture::class, ['website_id' => '$small.id$'], 'small_group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$small_group.id$'], 'small_1'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$small_group.id$'], 'small_2'),
        DataFixture(WebsiteFixture::class, as: 'big_a'),
        DataFixture(GroupFixture::class, ['website_id' => '$big_a.id$'], 'big_a_group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$big_a_group.id$'], 'big_a_1'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$big_a_group.id$'], 'big_a_2'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$big_a_group.id$'], 'big_a_3'),
        DataFixture(WebsiteFixture::class, as: 'big_b'),
        DataFixture(GroupFixture::class, ['website_id' => '$big_b.id$'], 'big_b_group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$big_b_group.id$'], 'big_b_1'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$big_b_group.id$'], 'big_b_2'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$big_b_group.id$'], 'big_b_3'),
        DataFixture(ProductFixture::class, ['website_ids' => ['$small.id$']], 'in_two_store_views'),
        DataFixture(
            ProductFixture::class,
            ['website_ids' => [1, '$small.id$', '$big_a.id$', '$big_b.id$']],
            'in_nine_store_views'
        ),
    ]
    public function testTheNumberOfQueriesDoesNotGrowWithTheNumberOfStoreViews(): void
    {
        $few = $this->loadProduct('in_two_store_views');
        $many = $this->loadProduct('in_nine_store_views');

        // Warm the caches every edit page has anyway: store, config and attribute metadata.
        $this->buttonData($few);
        $this->buttonData($many);

        [$fewQueries, $fewData] = $this->countQueries(fn () => $this->buttonData($few));
        [$manyQueries, $manyData] = $this->countQueries(fn () => $this->buttonData($many));

        self::assertCount(1, $fewData['websites']);
        self::assertCount(4, $manyData['websites']);
        self::assertSame(
            $fewQueries,
            $manyQueries,
            "2 store views took {$fewQueries} queries but 9 store views took {$manyQueries}."
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buttonData(\Magento\Catalog\Api\Data\ProductInterface $product): array
    {
        $locator = $this->createStub(LocatorInterface::class);
        $locator->method('getProduct')->willReturn($product);

        return Bootstrap::getObjectManager()->create(ViewOnFrontend::class, ['locator' => $locator])->getButtonData();
    }

    private function loadProduct(string $fixtureName): \Magento\Catalog\Api\Data\ProductInterface
    {
        $fixture = DataFixtureStorageManager::getStorage()->get($fixtureName);
        self::assertNotNull($fixture, "No fixture named {$fixtureName}.");

        return Bootstrap::getObjectManager()->create(ProductRepositoryInterface::class)
            ->getById((int) $fixture->getId(), true, 0, true);
    }

    /**
     * @return array{int, mixed}
     */
    private function countQueries(callable $action): array
    {
        $profiler = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection()->getProfiler();
        $wasEnabled = $profiler->getEnabled();
        $profiler->clear();
        $profiler->setEnabled(true);
        try {
            $result = $action();
            $count = (int) $profiler->getTotalNumQueries();
        } finally {
            $profiler->setEnabled($wasEnabled);
        }

        return [$count, $result];
    }
}
