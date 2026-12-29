<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Integration\Controller\Adminhtml\Product;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\CatalogUrlRewrite\Model\ProductScopeRewriteGenerator;
use Magento\Config\Model\ResourceModel\Config as ConfigResource;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Group as GroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Request;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Magento\UrlRewrite\Test\Fixture\UrlRewrite as UrlRewriteFixture;
use Nfourteen\ViewOnFrontend\Api\ProductPreviewUrlInterface;

/**
 * Website and store fixtures can't be created inside the per-test transaction, so these tests run without
 * DB isolation and remove what they created. The admin area is loaded before products are created, as in
 * the admin; otherwise the authorization object is built for the global area and the edit page is denied.
 */
#[
    AppArea('adminhtml'),
    AppIsolation(true),
    DbIsolation(false),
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
]
class StoreConfigurationTest extends AbstractBackendController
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

    /** @var callable[] */
    private array $cleanUp = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanUp) as $undo) {
            $undo();
        }
        $this->cleanUp = [];
        $this->reinitConfig();
        parent::tearDown();
    }

    public function testAStoreViewWithoutHttpsOnTheStorefrontGetsItsHttpUrlWhenTheAdminUsesHttps(): void
    {
        $this->setStoreConfig('ch_de', [
            Store::XML_PATH_SECURE_IN_FRONTEND => '0',
            Store::XML_PATH_UNSECURE_BASE_LINK_URL => 'http://ch-de.example.test/',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://secure.example.test/',
        ]);
        $this->setStoreConfig('ch_fr', [
            Store::XML_PATH_SECURE_IN_FRONTEND => '0',
            Store::XML_PATH_UNSECURE_BASE_LINK_URL => 'http://ch-fr.example.test/',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://secure.example.test/',
        ]);
        $product = $this->createProduct();

        $links = $this->linksWhileTheAdminUsesHttps($product);

        self::assertStringStartsWith('http://ch-de.example.test/', $links['German']);
        self::assertStringStartsWith('http://ch-fr.example.test/', $links['French']);
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testAStoreViewWithHttpsOnTheStorefrontGetsItsHttpsUrlWhenTheAdminUsesHttp(): void
    {
        $this->setStoreConfig('ch_de', [
            Store::XML_PATH_SECURE_IN_FRONTEND => '1',
            Store::XML_PATH_UNSECURE_BASE_LINK_URL => 'http://ch-de.example.test/',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://ch-de.example.test/',
        ]);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertStringStartsWith('https://ch-de.example.test/', $links['German']);
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testWithoutWebServerRewritesLinksGoThroughTheFrontController(): void
    {
        $this->setScriptFilenameToPubIndex();
        $this->setDefaultConfig([Store::XML_PATH_USE_REWRITES => '0']);
        $product = $this->createProduct();

        $links = $this->links($product);

        foreach ($links as $storeView => $href) {
            self::assertStringContainsString('/index.php/', $href, $storeView);
        }
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testWithoutWebServerRewritesForAWebsiteOnlyItsStoreViewsGoThroughTheFrontController(): void
    {
        $this->setScriptFilenameToPubIndex();
        $this->setDefaultConfig([Store::XML_PATH_USE_REWRITES => '1']);
        $this->setWebsiteConfig('switzerland', [Store::XML_PATH_USE_REWRITES => '0']);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertStringNotContainsString('/index.php/', $links['Default Store View']);
        self::assertStringContainsString('/index.php/', $links['German']);
        self::assertStringContainsString('/index.php/', $links['French']);
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testWithoutWebServerRewritesForAStoreViewOnlyItGoesThroughTheFrontController(): void
    {
        $this->setScriptFilenameToPubIndex();
        $this->setDefaultConfig([Store::XML_PATH_USE_REWRITES => '1']);
        $this->setStoreConfig('ch_fr', [Store::XML_PATH_USE_REWRITES => '0']);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertStringNotContainsString('/index.php/', $links['Default Store View']);
        self::assertStringNotContainsString('/index.php/', $links['German']);
        self::assertStringContainsString('/index.php/', $links['French']);
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testWithStoreCodesInUrlsStoreViewsOnOneDomainAreToldApartByTheirPath(): void
    {
        $this->setDefaultConfig([Store::XML_PATH_STORE_IN_URL => '1']);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertStringContainsString('/' . $this->storeCode('ch_de') . '/', $links['German']);
        self::assertStringContainsString('/' . $this->storeCode('ch_fr') . '/', $links['French']);
        $this->assertEachLinkOpensTheProductPage($product, $links, named: false);
    }

    public function testEachStoreViewsProductUrlSuffixIsUsed(): void
    {
        $this->setDefaultConfig(['catalog/seo/product_url_suffix' => '.html']);
        $this->setStoreConfig('ch_fr', ['catalog/seo/product_url_suffix' => '.htm']);
        $this->setStoreConfig('ch_de', ['catalog/seo/product_url_suffix' => '']);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertSame($product->getUrlKey() . '.html', $this->pathOf($links, 'Default Store View'));
        self::assertSame($product->getUrlKey() . '.htm', $this->pathOf($links, 'French'));
        self::assertSame($product->getUrlKey(), $this->pathOf($links, 'German'));
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testWithCategoryPathsInProductUrlsLinksUseTheProductsOwnUrl(): void
    {
        $this->setDefaultConfig([
            'catalog/seo/generate_category_product_rewrites' => '1',
            'catalog/seo/product_use_categories' => '1',
        ]);
        $this->assertLinksUseTheProductsOwnUrl(...$this->productWithCategoryRewrites());
    }

    public function testWithCategoryPathsButNoCategoryRewritesLinksUseTheProductsOwnUrl(): void
    {
        $this->setDefaultConfig([
            'catalog/seo/generate_category_product_rewrites' => '0',
            'catalog/seo/product_use_categories' => '1',
        ]);
        $category = $this->apply(CategoryFixture::class, []);
        $product = $this->createProduct(['category_ids' => [$category->getId()]]);
        self::assertEmpty(
            $this->rewrites($product, fn (UrlRewrite $rewrite) => (bool) $rewrite->getMetadata()),
            'The test needs a product without category URL rewrites.'
        );

        $this->assertLinksUseTheProductsOwnUrl($product, $this->links($product));
    }

    public function testWithCategoryRewritesButNoCategoryPathsLinksUseTheProductsOwnUrl(): void
    {
        $this->setDefaultConfig([
            'catalog/seo/generate_category_product_rewrites' => '1',
            'catalog/seo/product_use_categories' => '0',
        ]);
        $this->assertLinksUseTheProductsOwnUrl(...$this->productWithCategoryRewrites());
    }

    public function testWithCategoryPathsForAWebsiteLinksUseTheProductsOwnUrl(): void
    {
        $this->setDefaultConfig(['catalog/seo/generate_category_product_rewrites' => '1']);
        $this->setWebsiteConfig('switzerland', ['catalog/seo/product_use_categories' => '1']);

        $this->assertLinksUseTheProductsOwnUrl(...$this->productWithCategoryRewrites());
    }

    public function testWithCategoryPathsForAStoreViewLinksUseTheProductsOwnUrl(): void
    {
        $this->setDefaultConfig(['catalog/seo/generate_category_product_rewrites' => '1']);
        $this->setStoreConfig('ch_fr', ['catalog/seo/product_use_categories' => '1']);

        $this->assertLinksUseTheProductsOwnUrl(...$this->productWithCategoryRewrites());
    }

    public function testStoreCodesFrontControllerHttpsAndSuffixesTogetherStillOpenTheProductPage(): void
    {
        $this->setScriptFilenameToPubIndex();
        $this->setDefaultConfig([
            Store::XML_PATH_STORE_IN_URL => '1',
            Store::XML_PATH_USE_REWRITES => '0',
            Store::XML_PATH_SECURE_IN_FRONTEND => '1',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://shop.example.test/',
            'catalog/seo/product_url_suffix' => '.html',
        ]);
        $this->setStoreConfig('ch_fr', ['catalog/seo/product_url_suffix' => '.htm']);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertStringStartsWith(
            'https://shop.example.test/index.php/' . $this->storeCode('ch_de') . '/',
            $links['German']
        );
        self::assertStringStartsWith(
            'https://shop.example.test/index.php/' . $this->storeCode('ch_fr') . '/',
            $links['French']
        );
        self::assertSame($product->getUrlKey() . '.htm', $this->pathOf($links, 'French'));
        $this->assertEachLinkOpensTheProductPage($product, $links, named: false);
    }

    public function testFrontControllerAndCategoryPathsTogetherStillNameTheStoreViewOnOneDomain(): void
    {
        $this->setScriptFilenameToPubIndex();
        $this->setDefaultConfig([
            Store::XML_PATH_USE_REWRITES => '0',
            'catalog/seo/generate_category_product_rewrites' => '1',
            'catalog/seo/product_use_categories' => '1',
        ]);
        $this->assertLinksUseTheProductsOwnUrl(...$this->productWithCategoryRewrites());
    }

    public function testAfterTheUrlKeyChangesLinksUseTheNewUrlNotTheRedirect(): void
    {
        $this->setDefaultConfig(['catalog/seo/save_rewrites_history' => '1']);
        $product = $this->createProduct();
        $oldUrlKey = $product->getUrlKey();
        $product = $this->saveUrlKey($product, $oldUrlKey . '-renamed', Store::DEFAULT_STORE_ID);
        self::assertNotEmpty(
            $this->rewrites($product, fn (UrlRewrite $rewrite) => (int) $rewrite->getRedirectType() === 301),
            'The test needs a redirect from the old URL.'
        );

        $links = $this->links($product);

        foreach ($links as $storeView => $href) {
            self::assertStringContainsString($oldUrlKey . '-renamed', $href, $storeView);
        }
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testWithWebsiteScopedUrlRewritesEveryStoreViewOfTheWebsiteUsesItsUrlKey(): void
    {
        $this->setDefaultConfig([
            ProductScopeRewriteGenerator::URL_REWRITE_SCOPE_CONFIG_PATH =>
                ProductScopeRewriteGenerator::WEBSITE_URL_REWRITE_SCOPE,
        ]);
        $product = $this->createProduct();
        $this->saveUrlKey($product, 'schweizer-produkt', $this->fixtureId('ch_de'));

        $links = $this->links($product);

        self::assertStringContainsString('/schweizer-produkt', $links['German']);
        self::assertStringContainsString('/schweizer-produkt', $links['French']);
        self::assertStringNotContainsString('/schweizer-produkt', $links['Default Store View']);
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testWithStoreViewScopedUrlRewritesOnlyThatStoreViewUsesItsUrlKey(): void
    {
        $product = $this->createProduct();
        $this->saveUrlKey($product, 'deutsches-produkt', $this->fixtureId('ch_de'));

        $links = $this->links($product);

        self::assertStringContainsString('/deutsches-produkt', $links['German']);
        self::assertStringNotContainsString('/deutsches-produkt', $links['French']);
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testAnAdminAddedUrlRewriteForTheProductDoesNotReplaceItsOwnUrl(): void
    {
        $product = $this->createProduct();
        $this->apply(UrlRewriteFixture::class, [
            UrlRewrite::ENTITY_TYPE => 'product',
            UrlRewrite::ENTITY_ID => $product->getId(),
            UrlRewrite::REQUEST_PATH => 'summer-sale-boots',
            UrlRewrite::TARGET_PATH => 'catalog/product/view/id/' . $product->getId(),
            UrlRewrite::STORE_ID => Store::DISTRO_STORE_ID,
        ]);

        $links = $this->links($product);

        self::assertSame($product->getUrlKey() . '.html', $this->pathOf($links, 'Default Store View'));
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testAProductHiddenByDefaultButVisibleInOneStoreViewLinksToARealPage(): void
    {
        $product = $this->createProduct(['visibility' => Visibility::VISIBILITY_NOT_VISIBLE]);
        $product = $this->productRepository()->get($product->getSku(), true, $this->fixtureId('ch_de'), true);
        $product->setVisibility(Visibility::VISIBILITY_BOTH);
        $this->productRepository()->save($product);

        $links = $this->openedUrls($this->productId($product));

        self::assertCount(1, $links, 'Only the German store view shows the product.');
        $this->assertOpensTheProductPage($product, current($links), $this->storeCode('ch_de'), true);
    }

    public function testSettingsSavedForAWebsiteReachEachOfItsStoreViews(): void
    {
        $this->setWebsiteConfig('switzerland', [
            Store::XML_PATH_SECURE_IN_FRONTEND => '1',
            Store::XML_PATH_UNSECURE_BASE_LINK_URL => 'http://ch.example.test/',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://ch.example.test/',
            'catalog/seo/product_url_suffix' => '.htm',
        ]);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertSame($product->getUrlKey() . '.htm', $this->pathOf($links, 'German'));
        self::assertSame($product->getUrlKey() . '.htm', $this->pathOf($links, 'French'));
        self::assertStringStartsWith('https://ch.example.test/', $links['German']);
        self::assertStringStartsWith('https://ch.example.test/', $links['French']);
        self::assertSame($product->getUrlKey() . '.html', $this->pathOf($links, 'Default Store View'));
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testSettingsSavedForTheWholeInstallReachEveryStoreView(): void
    {
        $this->setDefaultConfig([
            Store::XML_PATH_SECURE_IN_FRONTEND => '1',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://shop.example.test/',
        ]);
        $product = $this->createProduct();

        $links = $this->links($product);

        foreach ($links as $storeView => $href) {
            self::assertStringStartsWith('https://shop.example.test/', $href, $storeView);
        }
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    public function testAStoreViewWithoutAUrlRewriteForTheProductLinksToTheProductRoute(): void
    {
        $product = $this->createProduct();
        $this->get(UrlPersistInterface::class)->deleteByData([
            UrlRewrite::ENTITY_ID => $this->productId($product),
            UrlRewrite::ENTITY_TYPE => 'product',
            UrlRewrite::STORE_ID => $this->fixtureId('ch_de'),
        ]);

        $links = $this->links($product);

        self::assertSame(
            'catalog/product/view/id/' . $this->productId($product),
            $this->pathOf($links, 'German')
        );
        self::assertSame($product->getUrlKey() . '.html', $this->pathOf($links, 'French'));
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    /**
     * Without ___store, the shared domain opens the Default Store View.
     */
    public function testAStoreViewSharingItsDomainOnlyWithAStoreViewTheProductIsNotInIsStillNamed(): void
    {
        $this->setStoreConfig('ch_fr', [Store::XML_PATH_UNSECURE_BASE_LINK_URL => 'http://ch-fr.example.test/']);
        $websiteId = $this->fixtureId('switzerland');
        $product = $this->createProduct(['website_ids' => [$websiteId]]);

        $xpath = $this->dispatchEditPage($this->productId($product));
        $links = [];
        foreach ($this->elements($xpath, '//li[contains(@class, "view-on-frontend-store")]/a') as $link) {
            $links[trim($link->textContent)] = $link->getAttribute('href');
        }

        self::assertSame(['French', 'German'], array_keys($links));
        parse_str((string) parse_url($links['German'], PHP_URL_QUERY), $german);
        self::assertSame($this->storeCode('ch_de'), $german['___store'] ?? null);
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    /**
     * @param array<string, string> $values value by config path
     */
    private function setWebsiteConfig(string $websiteFixture, array $values): void
    {
        $websiteId = $this->fixtureId($websiteFixture);
        $resource = $this->get(ConfigResource::class);
        foreach ($values as $path => $value) {
            $resource->saveConfig($path, $value, 'websites', $websiteId);
            $this->cleanUp[] = fn () => $resource->deleteConfig($path, 'websites', $websiteId);
        }
        $this->reinitConfig();
    }

    /**
     * @param array<string, string> $values value by config path
     */
    private function setStoreConfig(string $storeFixture, array $values): void
    {
        $storeId = $this->fixtureId($storeFixture);
        $resource = $this->get(ConfigResource::class);
        foreach ($values as $path => $value) {
            $resource->saveConfig($path, $value, 'stores', $storeId);
            $this->cleanUp[] = fn () => $resource->deleteConfig($path, 'stores', $storeId);
        }
        $this->reinitConfig();
    }

    /**
     * @param array<string, string> $values value by config path
     */
    private function setDefaultConfig(array $values): void
    {
        $resource = $this->get(ConfigResource::class);
        $connection = $resource->getConnection();
        self::assertNotFalse($connection);
        foreach ($values as $path => $value) {
            $previous = $connection->fetchCol(
                $connection->select()
                    ->from($resource->getMainTable(), 'value')
                    ->where('path = ?', $path)
                    ->where('scope = ?', ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
                    ->where('scope_id = 0')
            );
            $resource->saveConfig($path, $value);
            $this->cleanUp[] = $previous === []
                ? fn () => $resource->deleteConfig($path)
                : fn () => $resource->saveConfig($path, $previous[0]);
        }
        $this->reinitConfig();
    }

    /**
     * Reloads configuration and store views, which keep their base URLs and https setting in memory.
     */
    private function reinitConfig(): void
    {
        $this->get(ReinitableConfigInterface::class)->reinit();
        $this->get(StoreManagerInterface::class)->reinitStores();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createProduct(array $data = []): Product
    {
        $websiteId = $this->fixtureId('switzerland');
        $product = $this->apply(ProductFixture::class, $data + ['website_ids' => [1, $websiteId]]);

        return $this->loadProduct($product->getSku(), false, Store::DEFAULT_STORE_ID);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function apply(string $fixtureClass, array $data): \Magento\Framework\DataObject
    {
        $fixture = $this->_objectManager->create($fixtureClass);
        $result = $fixture->apply($data);
        $this->cleanUp[] = fn () => $fixture->revert($result);

        return $result;
    }

    private function saveUrlKey(ProductInterface $product, string $urlKey, int $storeId): Product
    {
        $scoped = $this->loadProduct($product->getSku(), true, $storeId);
        $scoped->setUrlKey($urlKey);
        $scoped->setData('save_rewrites_history', true);
        $this->productRepository()->save($scoped);

        return $this->loadProduct($product->getSku(), false, Store::DEFAULT_STORE_ID);
    }

    private function loadProduct(string $sku, bool $editMode, int $storeId): Product
    {
        $product = $this->productRepository()->get($sku, $editMode, $storeId, true);
        self::assertInstanceOf(Product::class, $product);

        return $product;
    }

    private function productRepository(): ProductRepositoryInterface
    {
        return $this->get(ProductRepositoryInterface::class);
    }

    /**
     * @return UrlRewrite[]
     */
    private function rewrites(ProductInterface $product, callable $filter): array
    {
        return array_filter(
            $this->get(UrlFinderInterface::class)->findAllByData([
                UrlRewrite::ENTITY_ID => $this->productId($product),
                UrlRewrite::ENTITY_TYPE => 'product',
            ]),
            $filter
        );
    }

    /**
     * @return string[] href keyed by store view name, with the main website's default store view, whatever the
     *                  install calls it, under "Default Store View"
     */
    private function links(ProductInterface $product): array
    {
        $xpath = $this->dispatchEditPage($this->productId($product));

        $defaultName = $this->defaultStoreView()->getName();
        $links = [];
        foreach ($this->elements($xpath, '//li[contains(@class, "view-on-frontend-store")]/a') as $link) {
            $name = trim($link->textContent);
            $links[$name === $defaultName ? 'Default Store View' : $name] = $link->getAttribute('href');
        }
        self::assertSame(
            ['Default Store View', 'French', 'German'],
            array_keys($links),
            'The tests need a main website with only its default store view.'
        );

        return $links;
    }

    /**
     * @return array<string, string> store code keyed by the store view names links() uses
     */
    private function storeCodesByName(): array
    {
        return [
            'Default Store View' => $this->defaultStoreView()->getCode(),
            'German' => $this->storeCode('ch_de'),
            'French' => $this->storeCode('ch_fr'),
        ];
    }

    private function defaultStoreView(): StoreInterface
    {
        $store = $this->get(StoreManagerInterface::class)->getDefaultStoreView();
        self::assertNotNull($store, 'The install has no default store view.');

        return $store;
    }

    /**
     * @return string[] link keyed by store view name
     */
    private function linksWhileTheAdminUsesHttps(ProductInterface $product): array
    {
        $this->request()->getServer()->set('HTTPS', 'on');
        self::assertTrue($this->request()->isSecure());

        $stores = [];
        foreach ([$this->storeCode('ch_de'), $this->storeCode('ch_fr')] as $code) {
            $store = $this->get(StoreManagerInterface::class)->getStore($code);
            $stores[(int) $store->getId()] = $store;
        }
        $urls = $this->get(ProductPreviewUrlInterface::class)->getUrls($product, $stores);

        return array_combine(['German', 'French'], array_values($urls));
    }

    /**
     * @return string[]
     */
    private function openedUrls(int $productId): array
    {
        $xpath = $this->dispatchEditPage($productId);
        $urls = [];
        foreach ($this->elements($xpath, '//li[contains(@class, "view-on-frontend-store")]/a') as $link) {
            $urls[] = $link->getAttribute('href');
        }

        return $urls;
    }

    /**
     * @return array{0: Product, 1: string[]} a product in a category, and its links
     */
    private function productWithCategoryRewrites(): array
    {
        $category = $this->apply(CategoryFixture::class, []);
        $product = $this->createProduct(['category_ids' => [$category->getId()]]);
        self::assertNotEmpty(
            $this->rewrites($product, fn (UrlRewrite $rewrite) => (bool) $rewrite->getMetadata()),
            'The test needs category URL rewrites for the product.'
        );
        $this->moveOwnUrlsBehindCategoryUrls($product);

        return [$product, $this->links($product)];
    }

    /**
     * Magento writes a product's own URL first, so code that took the first URL it found would look right
     * without these rows being reordered.
     */
    private function moveOwnUrlsBehindCategoryUrls(ProductInterface $product): void
    {
        $resource = $this->get(ResourceConnection::class);
        $resource->getConnection()->update(
            $resource->getTableName('url_rewrite'),
            ['url_rewrite_id' => new Expression('url_rewrite_id + 1000000')],
            ['entity_type = ?' => 'product', 'entity_id = ?' => $this->productId($product), 'metadata IS NULL']
        );
    }

    /**
     * @param string[] $links href keyed by store view name
     */
    private function assertLinksUseTheProductsOwnUrl(Product $product, array $links): void
    {
        $codes = $this->storeCodesByName();
        foreach ($links as $storeView => $href) {
            self::assertSame($product->getUrlKey() . '.html', $this->requestPath($href, $codes[$storeView]));
        }
        $this->assertEachLinkOpensTheProductPage($product, $links);
    }

    /**
     * @param string[] $links href keyed by store view name
     * @param bool $named whether each link must name its store view with ___store, as Magento does on an install
     *                    with several store views unless store codes are in URLs
     */
    private function assertEachLinkOpensTheProductPage(
        ProductInterface $product,
        array $links,
        bool $named = true
    ): void {
        $codes = $this->storeCodesByName();
        foreach ($links as $storeView => $href) {
            $this->assertOpensTheProductPage($product, $href, $codes[$storeView], $named);
        }
    }

    private function assertOpensTheProductPage(
        ProductInterface $product,
        string $href,
        string $storeCode,
        bool $named
    ): void {
        /** @var Store $store */
        $store = $this->get(StoreManagerInterface::class)->getStore($storeCode);
        $requestPath = $this->requestPath($href, $storeCode);

        parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
        self::assertSame($named ? $storeCode : null, $query['___store'] ?? null, $href);

        $productId = $this->productId($product);
        $productRoute = 'catalog/product/view/id/' . $productId;
        if ($requestPath === $productRoute) {
            return;
        }
        $rewrite = $this->get(UrlFinderInterface::class)->findOneByData([
            UrlRewrite::REQUEST_PATH => $requestPath,
            UrlRewrite::STORE_ID => (int) $store->getId(),
        ]);
        self::assertNotNull($rewrite, "{$storeCode} has no page at {$requestPath}.");
        self::assertSame(0, (int) $rewrite->getRedirectType(), "{$href} redirects.");
        self::assertSame($productRoute, $rewrite->getTargetPath(), "{$href} is not the product page.");
    }

    private function dispatchEditPage(int $productId): DOMXPath
    {
        $this->dispatch('backend/catalog/product/edit/id/' . $productId);
        self::assertSame(200, $this->response()->getHttpResponseCode());

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($this->response()->getBody());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    /**
     * @param string[] $links href keyed by store view name, as links() gives them
     */
    private function pathOf(array $links, string $storeView): string
    {
        return $this->requestPath($links[$storeView], $this->storeCodesByName()[$storeView]);
    }

    private function requestPath(string $href, string $storeCode): string
    {
        /** @var Store $store */
        $store = $this->get(StoreManagerInterface::class)->getStore($storeCode);
        $baseUrl = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isFrontUrlSecure());
        self::assertNotEmpty($baseUrl);
        self::assertStringStartsWith($baseUrl, $href, "{$href} is not on {$storeCode}'s storefront URL.");

        return rtrim(substr(explode('?', $href, 2)[0], strlen($baseUrl)), '/');
    }

    private function setScriptFilenameToPubIndex(): void
    {
        $root = $this->get(DirectoryList::class)->getRoot();
        $this->request()->getServer()->set('SCRIPT_FILENAME', $root . '/pub/index.php');
    }

    private function fixtureId(string $name): int
    {
        $fixture = DataFixtureStorageManager::getStorage()->get($name);
        self::assertNotNull($fixture, "No fixture named {$name}.");

        return (int) $fixture->getId();
    }

    private function request(): Request
    {
        $request = $this->getRequest();
        self::assertInstanceOf(Request::class, $request);

        return $request;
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
    private function elements(DOMXPath $xpath, string $query): array
    {
        $nodes = $xpath->query($query);
        self::assertNotFalse($nodes);

        $elements = [];
        foreach ($nodes as $node) {
            self::assertInstanceOf(DOMElement::class, $node);
            $elements[] = $node;
        }

        return $elements;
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

    private function productId(ProductInterface $product): int
    {
        return (int) $product->getId();
    }

    private function storeCode(string $storeFixture): string
    {
        $store = DataFixtureStorageManager::getStorage()->get($storeFixture);
        self::assertNotNull($store, "No fixture named {$storeFixture}.");

        return (string) $store->getCode();
    }
}
