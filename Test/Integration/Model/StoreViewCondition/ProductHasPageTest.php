<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Integration\Model\StoreViewCondition;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Group as GroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Nfourteen\ViewOnFrontend\Model\StoreViewCondition\ProductHasPage;
use PHPUnit\Framework\TestCase;

/**
 * Website and store fixtures can't be created inside the per-test transaction, so these tests run without
 * DB isolation and rely on the fixtures to remove what they created.
 */
#[
    AppIsolation(true),
    DbIsolation(false),
]
class ProductHasPageTest extends TestCase
{
    /** @var DataFixtureStorage|null */
    private ?DataFixtureStorage $fixtures = null;

    protected function setUp(): void
    {
        $this->fixtures = DataFixtureStorageManager::getStorage();
    }

    #[
        DataFixture(WebsiteFixture::class, as: 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_de'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_fr'),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testWithOnlyDefaultValuesEveryStoreViewHasThePage(): void
    {
        self::assertSame(['default', 'ch_de', 'ch_fr'], $this->storeViewsWithPage());
    }

    #[
        DataFixture(WebsiteFixture::class, as: 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_de'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_fr'),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testVisibilityIsJudgedPerStoreView(): void
    {
        $this->setValue('visibility', Visibility::VISIBILITY_NOT_VISIBLE, 'ch_de');
        $this->setValue('visibility', Visibility::VISIBILITY_IN_SEARCH, 'ch_fr');

        self::assertSame(['default', 'ch_fr'], $this->storeViewsWithPage());
    }

    #[
        DataFixture(WebsiteFixture::class, as: 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_de'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_fr'),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testAStoreViewValueOverridesTheDefaultValue(): void
    {
        $this->setValue('visibility', Visibility::VISIBILITY_NOT_VISIBLE, null);
        $this->setValue('visibility', Visibility::VISIBILITY_IN_CATALOG, 'ch_fr');

        self::assertSame(['ch_fr'], $this->storeViewsWithPage());
    }

    #[
        DataFixture(WebsiteFixture::class, as: 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_de'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_fr'),
        DataFixture(
            ProductFixture::class,
            ['website_ids' => [1, '$switzerland.id$'], 'status' => Status::STATUS_DISABLED],
            'product'
        ),
    ]
    public function testStatusIsJudgedPerWebsite(): void
    {
        $this->setValue('status', Status::STATUS_ENABLED, 'ch_de');

        self::assertSame(['ch_de', 'ch_fr'], $this->storeViewsWithPage());
    }

    /**
     * @return string[]
     */
    private function storeViewsWithPage(): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeManager = $objectManager->get(StoreManagerInterface::class);
        $product = $objectManager->create(ProductRepositoryInterface::class)
            ->getById($this->fixtureId('product'), true, 0, true);

        $stores = [];
        foreach ($product->getStoreIds() as $storeId) {
            $stores[(int) $storeId] = $storeManager->getStore($storeId);
        }
        ksort($stores);

        $kept = array_diff_key($stores, $objectManager->create(ProductHasPage::class)->failures($product, $stores));

        return array_values(array_map(fn ($store) => $this->codeOf((int) $store->getId()), $kept));
    }

    private function codeOf(int $storeId): string
    {
        foreach (['ch_de', 'ch_fr'] as $fixture) {
            if ($this->fixtureId($fixture) === $storeId) {
                return $fixture;
            }
        }

        return Bootstrap::getObjectManager()->get(StoreManagerInterface::class)->getStore($storeId)->getCode();
    }

    /**
     * Website-scoped attributes such as status apply to every store view of that website.
     */
    private function setValue(string $attributeCode, int $value, ?string $storeView): void
    {
        $storeId = $storeView === null ? Store::DEFAULT_STORE_ID : $this->fixtureId($storeView);

        Bootstrap::getObjectManager()->get(ProductAction::class)->updateAttributes(
            [$this->fixtureId('product')],
            [$attributeCode => $value],
            $storeId
        );
    }

    private function fixtureId(string $name): int
    {
        $fixture = $this->fixtures?->get($name);
        self::assertNotNull($fixture, "No fixture named {$name}.");

        return (int) $fixture->getId();
    }
}
