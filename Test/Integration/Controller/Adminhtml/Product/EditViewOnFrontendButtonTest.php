<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Integration\Controller\Adminhtml\Product;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config as AppConfig;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ResourceModel\Store as StoreResource;
use Magento\Store\Model\ResourceModel\Website as WebsiteResource;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\WebsiteFactory;
use Magento\Store\Test\Fixture\Group as GroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Nfourteen\ViewOnFrontend\Api\ProductPreviewUrlInterface;
use Nfourteen\ViewOnFrontend\Api\StoreViewConditionInterface;
use Nfourteen\ViewOnFrontend\Model\PreviewableStoreViews;
use Nfourteen\ViewOnFrontend\Model\ProductPreviewUrl;

/**
 * Website and store fixtures can't be created inside the per-test transaction, so these tests run
 * without DB isolation and rely on the fixtures to remove what they created.
 */
#[
    AppIsolation(true),
    DbIsolation(false),
]
class EditViewOnFrontendButtonTest extends AbstractBackendController
{
    /**
     * The button is on Magento's product edit page, which Magento_Catalog::products guards. The parent's
     * testAclHasAccess and testAclNoAccess dispatch this page with and without that resource.
     *
     * @var string
     */
    protected $resource = 'Magento_Catalog::products';

    /** @var string */
    protected $uri = 'backend/catalog/product/edit';

    /** @var DataFixtureStorage|null */
    private ?DataFixtureStorage $fixtures = null;

    /** @var callable[] */
    private array $cleanUp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = DataFixtureStorageManager::getStorage();
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanUp) as $undo) {
            $undo();
        }
        $this->cleanUp = [];
        $this->_objectManager->removeSharedInstance(ProductPreviewUrl::class);
        parent::tearDown();
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_de%uniqid%', 'name' => 'German'],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_fr%uniqid%', 'name' => 'French'],
            'ch_fr'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testAProductInSeveralWebsitesListsEachStoreViewUnderItsWebsite(): void
    {
        $this->setBaseLinkUrl('ch_de', 'https://ch-de.example.test/');
        $this->setBaseLinkUrl('ch_fr', 'https://ch-fr.example.test/');
        $productId = $this->fixtureId('product');

        $xpath = $this->dispatchEditPage($productId);
        $button = $this->findSplitButton($xpath);

        self::assertSame(['Main Website', 'Switzerland'], $this->websiteHeadings($xpath, $button));

        $links = $this->links($xpath, $button);
        self::assertSame(['Default Store View', 'French', 'German'], array_keys($links));
        self::assertStringStartsWith('https://ch-de.example.test/', $links['German']);
        self::assertStringStartsWith('https://ch-fr.example.test/', $links['French']);
        foreach ($links as $href) {
            $this->assertIsProductPageUrl($href);
        }
        // A domain of its own doesn't pick a store view unless the web server's run code says so.
        self::assertSame(
            $this->defaultStoreView()->getCode(),
            $this->queryParam($links['Default Store View'], '___store')
        );
        self::assertSame($this->storeCode('ch_de'), $this->queryParam($links['German'], '___store'));
        self::assertSame($this->storeCode('ch_fr'), $this->queryParam($links['French'], '___store'));

        foreach ($this->elements($xpath, './/a[contains(@class, "item")]', $button) as $link) {
            self::assertSame('_blank', $link->getAttribute('target'));
            // Without noreferrer, a storefront on the admin's host receives the admin URL and its secret key.
            self::assertSame('noopener noreferrer', $link->getAttribute('rel'));
        }
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Austria', 'sort_order' => '20'], 'austria'),
        DataFixture(GroupFixture::class, ['website_id' => '$austria.id$'], 'austria_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$austria_group.id$', 'code' => 'vof_at_de%uniqid%', 'name' => 'Austrian'],
            'at_de'
        ),
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland', 'sort_order' => '10'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            [
                'store_group_id' => '$switzerland_group.id$',
                'code' => 'vof_ch_de%uniqid%',
                'name' => 'German',
                'sort_order' => '20',
            ],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            [
                'store_group_id' => '$switzerland_group.id$',
                'code' => 'vof_ch_fr%uniqid%',
                'name' => 'French',
                'sort_order' => '10',
            ],
            'ch_fr'
        ),
        DataFixture(
            ProductFixture::class,
            ['website_ids' => [1, '$austria.id$', '$switzerland.id$']],
            'product'
        ),
    ]
    public function testTheDropdownFollowsTheSortOrderOfWebsitesAndStoreViews(): void
    {
        $this->assertDropdownOrder(
            $this->fixtureId('product'),
            ['Main Website', 'Switzerland', 'Austria'],
            ['Default Store View', 'French', 'German', 'Austrian']
        );
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Austria', 'sort_order' => '20'], 'austria'),
        DataFixture(GroupFixture::class, ['website_id' => '$austria.id$'], 'austria_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$austria_group.id$', 'code' => 'vof_at_de%uniqid%', 'name' => 'Austrian'],
            'at_de'
        ),
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland', 'sort_order' => '10'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            [
                'store_group_id' => '$switzerland_group.id$',
                'code' => 'vof_ch_de%uniqid%',
                'name' => 'German',
                'sort_order' => '20',
            ],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            [
                'store_group_id' => '$switzerland_group.id$',
                'code' => 'vof_ch_fr%uniqid%',
                'name' => 'French',
                'sort_order' => '10',
            ],
            'ch_fr'
        ),
        DataFixture(
            ProductFixture::class,
            ['website_ids' => [1, '$austria.id$', '$switzerland.id$']],
            'product'
        ),
    ]
    public function testTheDropdownFollowsSortOrdersChangedLater(): void
    {
        $this->setSortOrder(WebsiteFactory::class, WebsiteResource::class, $this->fixtureId('switzerland'), 30);
        $this->setSortOrder(StoreFactory::class, StoreResource::class, $this->fixtureId('ch_fr'), 30);

        $this->assertDropdownOrder(
            $this->fixtureId('product'),
            ['Main Website', 'Austria', 'Switzerland'],
            ['Default Store View', 'Austrian', 'German', 'French']
        );
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$switzerland_group.id$'], 'ch_de'),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testBothHalvesOfTheButtonOpenTheListAndNeitherOpensAPage(): void
    {
        $xpath = $this->dispatchEditPage($this->fixtureId('product'));
        $wrapper = $this->findSplitButton($xpath);
        [$main, $toggle] = iterator_to_array($wrapper->getElementsByTagName('button'));

        self::assertContains('secondary', $this->classes($wrapper));
        self::assertSame('View On Frontend', trim($main->textContent));
        self::assertStringContainsString('View On Frontend', $toggle->getAttribute('aria-label'));
        foreach ([$main, $toggle] as $half) {
            self::assertArrayHasKey('dropdown', json_decode($half->getAttribute('data-mage-init'), true) ?? []);
            self::assertSame('dropdown', $half->getAttribute('data-toggle'));
        }
        self::assertCount(1, $this->elements($xpath, './/ul[contains(@class, "dropdown-menu")]', $wrapper));
        self::assertNull($this->findListenerScript($xpath, 'window.open('), 'A half of the button opens a page.');
    }

    /**
     * Store views on one domain are told apart by ___store, so each link must name its store view.
     */
    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_de%uniqid%', 'name' => 'German'],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_fr%uniqid%', 'name' => 'French'],
            'ch_fr'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => ['$switzerland.id$']], 'product'),
    ]
    public function testStoreViewsSharingOneDomainEachGetALinkThatOpensThatStoreView(): void
    {
        $productId = $this->fixtureId('product');

        $xpath = $this->dispatchEditPage($productId);
        $links = $this->links($xpath, $this->findSplitButton($xpath));

        self::assertSame(['French', 'German'], array_keys($links));
        self::assertNotSame($links['German'], $links['French'], 'Both store views get the same link.');
        self::assertSame($this->storeCode('ch_de'), $this->queryParam($links['German'], '___store'));
        self::assertSame($this->storeCode('ch_fr'), $this->queryParam($links['French'], '___store'));
        foreach ($links as $href) {
            $this->assertIsProductPageUrl($href);
        }
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_de%uniqid%', 'name' => 'German'],
            'ch_de'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => ['$switzerland.id$']], 'product'),
    ]
    public function testAProductInOneStoreViewListsThatStoreView(): void
    {
        $this->setBaseLinkUrl('ch_de', 'https://ch-de.example.test/');
        $xpath = $this->dispatchEditPage($this->fixtureId('product'));
        $links = $this->links($xpath, $this->findSplitButton($xpath));

        self::assertSame(['German'], array_keys($links));
        self::assertStringStartsWith('https://ch-de.example.test/', $links['German']);
        $this->assertIsProductPageUrl($links['German']);
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_de%uniqid%', 'name' => 'German'],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_fr%uniqid%', 'name' => 'French'],
            'ch_fr'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testStoreViewsOfAWebsiteWhereTheProductIsDisabledAreListedDisabled(): void
    {
        $product = $this->product();
        $this->setProductValueInStoreView($product, 'status', Status::STATUS_DISABLED, 'ch_de');

        $xpath = $this->dispatchEditPage((int) $product->getId());
        $button = $this->findSplitButton($xpath);

        self::assertSame(['Default Store View'], array_keys($this->links($xpath, $button)));
        self::assertSame(
            ['French' => 'Product disabled', 'German' => 'Product disabled'],
            $this->disabledStoreViews($xpath, $button)
        );
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_de%uniqid%', 'name' => 'German'],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_fr%uniqid%', 'name' => 'French'],
            'ch_fr'
        ),
        DataFixture(
            ProductFixture::class,
            ['website_ids' => [1, '$switzerland.id$'], 'status' => Status::STATUS_DISABLED],
            'product'
        ),
    ]
    public function testAProductDisabledByDefaultButEnabledInAWebsiteGetsLinksForThatWebsite(): void
    {
        $product = $this->product();
        $this->setProductValueInStoreView($product, 'status', Status::STATUS_ENABLED, 'ch_de');

        $xpath = $this->dispatchEditPage((int) $product->getId());
        $links = $this->links($xpath, $this->findSplitButton($xpath));

        self::assertSame(['French', 'German'], array_keys($links));
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_de%uniqid%', 'name' => 'German'],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_fr%uniqid%', 'name' => 'French'],
            'ch_fr'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testAStoreViewWhereTheProductIsNotVisibleIsListedDisabled(): void
    {
        $product = $this->product();
        $this->setProductValueInStoreView($product, 'visibility', Visibility::VISIBILITY_NOT_VISIBLE, 'ch_fr');

        $xpath = $this->dispatchEditPage((int) $product->getId());
        $button = $this->findSplitButton($xpath);

        self::assertSame(['Default Store View', 'German'], array_keys($this->links($xpath, $button)));
        self::assertSame(['French' => 'Product not visible'], $this->disabledStoreViews($xpath, $button));
    }

    #[
        DataFixture(ProductFixture::class, ['status' => Status::STATUS_DISABLED], 'product'),
    ]
    public function testADisabledProductListsItsStoreViewDisabled(): void
    {
        $xpath = $this->dispatchEditPage($this->fixtureId('product'));
        $button = $this->findSplitButton($xpath);

        self::assertSame([], $this->links($xpath, $button));
        self::assertSame(['Default Store View' => 'Product disabled'], $this->disabledStoreViews($xpath, $button));
    }

    #[
        DataFixture(ProductFixture::class, ['website_ids' => []], 'product'),
    ]
    public function testAProductInNoWebsiteShowsWhyTheListIsEmpty(): void
    {
        $xpath = $this->dispatchEditPage($this->fixtureId('product'));

        self::assertSame('No store view shows this product', $this->emptyReason($xpath));
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => '<b>Swiss</b> & Co'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'name' => '<img src=x onerror=alert(1)>German'],
            'ch_de'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testNamesAdminsTypeAreShownAsText(): void
    {
        $xpath = $this->dispatchEditPage($this->fixtureId('product'));
        $button = $this->findSplitButton($xpath);

        $websites = $this->texts($xpath, './/li[contains(@class, "view-on-frontend-website")]', $button);

        self::assertContains('<b>Swiss</b> & Co', $websites);
        self::assertArrayHasKey('<img src=x onerror=alert(1)>German', $this->links($xpath, $button));
        self::assertCount(0, $this->elements($xpath, './/b | .//img', $button));
    }

    public function testTheNewProductPageShowsWhyTheListIsEmpty(): void
    {
        $this->dispatch('backend/catalog/product/new/set/4/type/simple');
        $xpath = $this->parse($this->response()->getBody());

        self::assertSame('Save the product first', $this->emptyReason($xpath));
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_de%uniqid%', 'name' => 'German'],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_fr%uniqid%', 'name' => 'French'],
            'ch_fr'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testAReplacementLinkServiceWithNoUrlForAStoreViewGetsTheProductRoute(): void
    {
        $service = new class ($this->fixtureId('ch_fr')) implements ProductPreviewUrlInterface {
            public function __construct(private int $skippedStoreId)
            {
            }

            public function getUrls(ProductInterface $product, array $stores): array
            {
                $urls = [];
                foreach ($stores as $storeId => $store) {
                    if ((int) $storeId !== $this->skippedStoreId) {
                        $urls[$storeId] = 'https://headless.example.test/' . $store->getCode();
                    }
                }

                return $urls;
            }
        };
        $this->_objectManager->addSharedInstance($service, ProductPreviewUrl::class);

        $productId = $this->fixtureId('product');
        $xpath = $this->dispatchEditPage($productId);
        $links = $this->links($xpath, $this->findSplitButton($xpath));

        self::assertSame(['Default Store View', 'French', 'German'], array_keys($links));
        self::assertSame(
            'https://headless.example.test/' . $this->defaultStoreView()->getCode(),
            $links['Default Store View']
        );
        self::assertSame('https://headless.example.test/' . $this->storeCode('ch_de'), $links['German']);
        self::assertStringContainsString("catalog/product/view/id/{$productId}", $links['French']);
        self::assertSame($this->storeCode('ch_fr'), $this->queryParam($links['French'], '___store'), $links['French']);
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'code' => 'vof_ch_de%uniqid%', 'name' => 'German'],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            [
                'store_group_id' => '$switzerland_group.id$',
                'code' => 'vof_ch_fr%uniqid%',
                'name' => 'French',
                'is_active' => 0,
            ],
            'ch_fr'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testAStoreViewThatIsSwitchedOffIsListedDisabled(): void
    {
        $xpath = $this->dispatchEditPage($this->fixtureId('product'));
        $button = $this->findSplitButton($xpath);

        self::assertSame(['Default Store View', 'German'], array_keys($this->links($xpath, $button)));
        self::assertSame(['French' => 'Store view disabled'], $this->disabledStoreViews($xpath, $button));
    }

    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            [
                'store_group_id' => '$switzerland_group.id$',
                'code' => 'vof_ch_fr%uniqid%',
                'name' => 'French',
                'is_active' => 0,
            ],
            'ch_fr'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$switzerland.id$']], 'product'),
    ]
    public function testAStoreViewFailingSeveralConditionsShowsTheFirstReason(): void
    {
        $product = $this->product();
        $this->setProductValueInStoreView($product, 'visibility', Visibility::VISIBILITY_NOT_VISIBLE, 'ch_fr');

        $xpath = $this->dispatchEditPage((int) $product->getId());

        self::assertSame(
            ['French' => 'Store view disabled'],
            $this->disabledStoreViews($xpath, $this->findSplitButton($xpath))
        );
    }

    /**
     * The product is in a website, so the list names its store views greyed out instead of saying that no store
     * view shows the product.
     */
    #[
        DataFixture(WebsiteFixture::class, ['name' => 'Switzerland'], 'switzerland'),
        DataFixture(GroupFixture::class, ['website_id' => '$switzerland.id$'], 'switzerland_group'),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'name' => 'German', 'is_active' => 0],
            'ch_de'
        ),
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => '$switzerland_group.id$', 'name' => 'French', 'is_active' => 0],
            'ch_fr'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => ['$switzerland.id$']], 'product'),
    ]
    public function testAProductWhoseWebsitesHaveOnlySwitchedOffStoreViewsListsEachGreyedOut(): void
    {
        $xpath = $this->dispatchEditPage($this->fixtureId('product'));
        $button = $this->findSplitButton($xpath);

        self::assertSame([], $this->links($xpath, $button));
        self::assertSame(
            ['French' => 'Store view disabled', 'German' => 'Store view disabled'],
            $this->disabledStoreViews($xpath, $button)
        );
        self::assertCount(0, $this->elements($xpath, './/li[contains(@class, "view-on-frontend-empty")]', $button));
    }

    #[
        DataFixture(
            StoreFixture::class,
            ['store_group_id' => 1, 'code' => 'vof_main_b%uniqid%', 'name' => 'Second'],
            'second'
        ),
        DataFixture(ProductFixture::class, ['website_ids' => [1]], 'product'),
    ]
    public function testAConditionThatGivesNoReasonShowsTheDefaultReason(): void
    {
        $secondId = $this->fixtureId('second');
        $silent = new class ($secondId) implements StoreViewConditionInterface {
            public function __construct(private int $storeId)
            {
            }

            public function failures(ProductInterface $product, array $stores): array
            {
                return isset($stores[$this->storeId]) ? [$this->storeId => ''] : [];
            }
        };
        $this->_objectManager->addSharedInstance(
            $this->_objectManager->create(PreviewableStoreViews::class, ['conditions' => [$silent]]),
            PreviewableStoreViews::class
        );
        $this->cleanUp[] = fn () => $this->_objectManager->removeSharedInstance(PreviewableStoreViews::class);

        $xpath = $this->dispatchEditPage($this->fixtureId('product'));

        self::assertSame(
            ['Second' => 'Product page unavailable'],
            $this->disabledStoreViews($xpath, $this->findSplitButton($xpath))
        );
    }

    /**
     * Magento leaves out ___store when the install has one store view (StoreManager::hasSingleStore()), whether
     * or not Single-Store Mode is switched on.
     */
    #[
        DataFixture(ProductFixture::class, as: 'product'),
    ]
    public function testOnAnInstallWithOneStoreViewTheLinkIsThePlainProductUrl(): void
    {
        self::assertTrue(
            $this->get(StoreManagerInterface::class)->hasSingleStore(),
            'The test needs an install with one store view.'
        );

        $xpath = $this->dispatchEditPage($this->fixtureId('product'));
        $href = $this->links($xpath, $this->findSplitButton($xpath))['Default Store View'];

        $this->assertIsProductPageUrl($href);
        self::assertNull($this->queryParam($href, '___store'), $href);
    }

    /**
     * Website-scoped attributes such as status apply to every store view of that website.
     */
    private function setProductValueInStoreView(
        ProductInterface $product,
        string $attributeCode,
        int $value,
        string $storeFixture
    ): void {
        $this->get(ProductAction::class)->updateAttributes(
            [(int) $product->getId()],
            [$attributeCode => $value],
            $this->fixtureId($storeFixture)
        );
    }

    private function emptyReason(DOMXPath $xpath): string
    {
        $button = $this->findSplitButton($xpath);
        self::assertSame([], $this->links($xpath, $button));
        $rows = $this->elements($xpath, './/li[contains(@class, "view-on-frontend-empty")]', $button);
        self::assertCount(1, $rows, 'The empty list gives no reason.');

        return trim($rows[0]->textContent);
    }

    /**
     * @return string[] reason keyed by store view name
     */
    private function disabledStoreViews(DOMXPath $xpath, DOMElement $button): array
    {
        $disabled = [];
        $query = './/li[contains(@class, "view-on-frontend-store")]/*[@aria-disabled="true"]';
        foreach ($this->elements($xpath, $query, $button) as $entry) {
            self::assertNotSame('a', $entry->tagName, 'A disabled store view is still a link.');
            $reason = $this->elements($xpath, './/*[contains(@class, "view-on-frontend-reason")]', $entry)[0] ?? null;
            self::assertNotNull($reason, 'A disabled store view has no reason.');
            $name = (string) $xpath->evaluate('normalize-space(text()[normalize-space()][1])', $entry);
            $disabled[$this->storeViewKey($name)] = trim($reason->textContent);
        }

        return $disabled;
    }

    private function assertIsProductPageUrl(string $href): void
    {
        $urlKey = $this->product()->getUrlKey();
        $path = (string) parse_url($href, PHP_URL_PATH);

        self::assertStringContainsString('/' . $urlKey, $path, "{$href} is not the product's URL.");
        self::assertStringNotContainsString('catalog/product/view', $path, "{$href} bypasses URL rewrites.");
        self::assertStringNotContainsString('_nosid', $href, "{$href} leaks the _nosid URL option.");
        self::assertStringNotContainsString('/' . $this->getAdminFrontName() . '/', $path, "{$href} is an admin URL.");
        self::assertStringNotContainsString('/key/', $path, "{$href} leaks the admin secret key.");
        self::assertNull($this->queryParam($href, 'SID'), "{$href} leaks the session id.");
    }

    private function getAdminFrontName(): string
    {
        $resolver = $this->_objectManager->get(FrontNameResolver::class);
        self::assertInstanceOf(FrontNameResolver::class, $resolver);

        return (string) $resolver->getFrontName();
    }

    private function queryParam(string $href, string $name): ?string
    {
        parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
        if (!isset($query[$name])) {
            return null;
        }
        self::assertIsString($query[$name]);

        return $query[$name];
    }

    private function dispatchEditPage(int $productId): DOMXPath
    {
        $this->dispatch('backend/catalog/product/edit/id/' . $productId);

        return $this->parse($this->response()->getBody());
    }

    private function parse(string $html): DOMXPath
    {
        self::assertSame(200, $this->response()->getHttpResponseCode());

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    /**
     * @return string[]
     */
    private function classes(DOMElement $element): array
    {
        $classes = preg_split('/\s+/', trim($element->getAttribute('class')));
        self::assertIsArray($classes);
        sort($classes);

        return $classes;
    }

    /**
     * @param string[] $websites website headers, in order
     * @param string[] $storeViews store view links, in order
     */
    private function assertDropdownOrder(int $productId, array $websites, array $storeViews): void
    {
        $xpath = $this->dispatchEditPage($productId);
        $button = $this->findSplitButton($xpath);

        self::assertSame($websites, $this->websiteHeadings($xpath, $button));
        self::assertSame($storeViews, array_keys($this->links($xpath, $button)));
    }

    /**
     * @param class-string $factoryClass
     * @param class-string $resourceClass
     */
    private function setSortOrder(string $factoryClass, string $resourceClass, int $id, int $sortOrder): void
    {
        $resource = $this->_objectManager->get($resourceClass);
        $model = $this->_objectManager->get($factoryClass)->create();
        $resource->load($model, $id);
        $previous = (int) $model->getData('sort_order');
        $model->setData('sort_order', $sortOrder);
        $resource->save($model);
        $this->cleanUp[] = function () use ($resource, $model, $previous): void {
            $model->setData('sort_order', $previous);
            $resource->save($model);
            $this->reloadStores();
        };
        $this->reloadStores();
    }

    /**
     * Store views and websites are read from the cached configuration, which the admin's save cleans.
     */
    private function reloadStores(): void
    {
        $this->get(TypeListInterface::class)->cleanType('config');
        $this->get(AppConfig::class)->clean();
        $this->get(StoreManagerInterface::class)->reinitStores();
    }

    private function product(): Product
    {
        $product = $this->fixtures?->get('product');
        self::assertInstanceOf(Product::class, $product);

        return $product;
    }

    private function fixtureId(string $name): int
    {
        $fixture = $this->fixtures?->get($name);
        self::assertNotNull($fixture, "No fixture named {$name}.");

        return (int) $fixture->getId();
    }

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function get(string $type): object
    {
        $object = $this->_objectManager->get($type);
        self::assertInstanceOf($type, $object);

        return $object;
    }

    private function response(): HttpResponse
    {
        $response = $this->getResponse();
        self::assertInstanceOf(HttpResponse::class, $response);

        return $response;
    }

    /**
     * @return list<DOMElement>
     */
    private function elements(DOMXPath $xpath, string $query, ?DOMNode $context = null): array
    {
        $nodes = $xpath->query($query, $context);
        self::assertNotFalse($nodes);

        $elements = [];
        foreach ($nodes as $node) {
            self::assertInstanceOf(DOMElement::class, $node);
            $elements[] = $node;
        }

        return $elements;
    }

    private function findSplitButton(DOMXPath $xpath): DOMElement
    {
        $buttons = $this->elements(
            $xpath,
            '//div[contains(@class, "actions-split") and contains(@class, "view-on-frontend")]'
        );
        self::assertCount(1, $buttons, 'Expected one "View On Frontend" split button.');

        return $buttons[0];
    }

    /**
     * @return string[] link href keyed by store view name, see storeViewKey()
     */
    private function links(DOMXPath $xpath, DOMElement $button): array
    {
        $links = [];
        foreach ($this->elements($xpath, './/li[contains(@class, "view-on-frontend-store")]/a', $button) as $link) {
            $links[$this->storeViewKey(trim($link->textContent))] = $link->getAttribute('href');
        }

        return $links;
    }

    /**
     * The main website's default store view goes by "Default Store View" here, whatever the install calls it.
     */
    private function storeViewKey(string $name): string
    {
        return $name === $this->defaultStoreView()->getName() ? 'Default Store View' : $name;
    }

    /**
     * @return string[] the website headings in order, the main website as "Main Website" whatever its name
     */
    private function websiteHeadings(DOMXPath $xpath, DOMElement $button): array
    {
        $mainWebsite = $this->get(StoreManagerInterface::class)->getWebsite($this->defaultStoreView()->getWebsiteId());

        return array_map(
            fn (string $name) => $name === $mainWebsite->getName() ? 'Main Website' : $name,
            $this->texts($xpath, './/li[contains(@class, "view-on-frontend-website")]', $button)
        );
    }

    private function defaultStoreView(): StoreInterface
    {
        $store = $this->get(StoreManagerInterface::class)->getDefaultStoreView();
        self::assertNotNull($store, 'The install has no default store view.');

        return $store;
    }

    /**
     * Sets the store view's link URLs for this test only, as a Config attribute does. An attribute can't name a
     * fixture store view, whose code is only known once the fixture has made it.
     */
    private function setBaseLinkUrl(string $storeFixture, string $baseUrl): void
    {
        $config = $this->get(MutableScopeConfigInterface::class);
        foreach ([Store::XML_PATH_UNSECURE_BASE_LINK_URL, Store::XML_PATH_SECURE_BASE_LINK_URL] as $path) {
            $config->setValue($path, $baseUrl, ScopeInterface::SCOPE_STORE, $this->storeCode($storeFixture));
        }
    }

    private function storeCode(string $storeFixture): string
    {
        $store = $this->fixtures?->get($storeFixture);
        self::assertNotNull($store, "No fixture named {$storeFixture}.");

        return (string) $store->getCode();
    }

    /**
     * @return string[]
     */
    private function texts(DOMXPath $xpath, string $query, DOMElement $context): array
    {
        $texts = [];
        foreach ($this->elements($xpath, $query, $context) as $node) {
            $texts[] = trim($node->textContent);
        }

        return $texts;
    }

    /**
     * Click handlers are attached by SecureHtmlRenderer in separate script tags, so find the one
     * that mentions every given fragment.
     */
    private function findListenerScript(DOMXPath $xpath, string ...$fragments): ?string
    {
        foreach ($this->elements($xpath, '//script') as $script) {
            $code = $script->textContent;
            $matches = array_filter($fragments, fn (string $fragment) => str_contains($code, $fragment));
            if (count($matches) === count($fragments)) {
                return $code;
            }
        }

        return null;
    }
}
