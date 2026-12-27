<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Test\Integration\Controller\Product;

use Laminas\Http\Header\HeaderInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Config\Model\ResourceModel\Config as ConfigResource;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\DataObject;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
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
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;
use Magento\TestFramework\Request as TestRequest;
use Magento\TestFramework\Response as TestResponse;
use Magento\TestFramework\TestCase\AbstractController;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Nfourteen\ViewOnFrontend\Api\ProductPreviewUrlInterface;
use Nfourteen\ViewOnFrontend\Model\PreviewableStoreViews;

/**
 * The test framework's request always reports localhost as its host, so Magento's redirect to the base URL
 * is turned off; StoreConfigurationTest checks that each link is on its store view's base URL.
 *
 * Website and store fixtures can't be created inside the per-test transaction, so these tests run without
 * DB isolation and remove what they created.
 */
#[
    AppArea('frontend'),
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
class PreviewLinkOpensProductPageTest extends AbstractController
{
    /** @var callable[] */
    private array $cleanUp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setDefaultConfig(['web/url/redirect_to_base' => '0']);
    }

    protected function tearDown(): void
    {
        // Magento only deletes products in a secure area, which the frontend area is not.
        $registry = $this->get(Registry::class);
        $registry->unregister('isSecureArea');
        $registry->register('isSecureArea', true);
        foreach (array_reverse($this->cleanUp) as $undo) {
            $undo();
        }
        $this->cleanUp = [];
        $registry->unregister('isSecureArea');
        $this->reinitConfig();
        parent::tearDown();
    }

    public function testOnTheInstallsOneDomainEachLinkOpensItsStoreView(): void
    {
        $this->assertEachLinkOpensTheProductPage($this->createProduct());
    }

    public function testWithADomainPerStoreViewEachLinkOpensItsStoreView(): void
    {
        $this->setStoreBaseUrl('ch_de', 'http://ch-de.example.test/');
        $this->setStoreBaseUrl('ch_fr', 'http://ch-fr.example.test/');

        $this->assertEachLinkOpensTheProductPage($this->createProduct());
    }

    public function testStoreViewsSharingADomainOfTheirOwnAreToldApart(): void
    {
        $this->setStoreBaseUrl('ch_de', 'http://ch.example.test/');
        $this->setStoreBaseUrl('ch_fr', 'http://ch.example.test/');

        $this->assertEachLinkOpensTheProductPage($this->createProduct());
    }

    public function testWithHttpsOnOneStoreViewsStorefrontItsLinkOpensOverHttps(): void
    {
        $this->setStoreConfig('ch_de', [
            Store::XML_PATH_SECURE_IN_FRONTEND => '1',
            Store::XML_PATH_UNSECURE_BASE_LINK_URL => 'http://ch-de.example.test/',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://ch-de.example.test/',
        ]);

        $this->assertEachLinkOpensTheProductPage($this->createProduct());
    }

    public function testWithStoreCodesInUrlsEachLinkOpensItsStoreView(): void
    {
        $this->setDefaultConfig([Store::XML_PATH_STORE_IN_URL => '1']);

        $this->assertEachLinkOpensTheProductPage($this->createProduct());
    }

    /**
     * The test install goes through index.php, so every other test covers web server rewrites switched
     * off. This is the other shape: links without index.php, as on most production stores.
     */
    public function testWithWebServerRewritesEachLinkOpensItsStoreView(): void
    {
        $this->setDefaultConfig([Store::XML_PATH_USE_REWRITES => '1']);
        $product = $this->createProduct();

        foreach ($this->links($product) as $href) {
            self::assertStringNotContainsString('/index.php/', $href);
        }
        $this->assertEachLinkOpensTheProductPage($product);
    }

    /**
     * The storefront picks a store view by host, not by scheme or index.php, so these two store views share
     * a host although their base URLs differ.
     */
    public function testStoreViewsOnOneHostWithAndWithoutWebServerRewritesAreToldApart(): void
    {
        $this->setScriptFilenameToPubIndex();
        $this->setDefaultConfig([Store::XML_PATH_USE_REWRITES => '1']);
        $this->setStoreBaseUrl('ch_de', 'http://ch.example.test/');
        $this->setStoreBaseUrl('ch_fr', 'http://ch.example.test/');
        $this->setStoreConfig('ch_fr', [Store::XML_PATH_USE_REWRITES => '0']);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertStringStartsWith('http://ch.example.test/', $links[$this->storeId('ch_de')]);
        self::assertStringNotContainsString('/index.php/', $links[$this->storeId('ch_de')]);
        self::assertStringStartsWith('http://ch.example.test/index.php/', $links[$this->storeId('ch_fr')]);
        $this->assertEachLinkOpensTheProductPage($product);
    }

    public function testStoreViewsOnOneHostWithAndWithoutHttpsAreToldApart(): void
    {
        $this->setStoreConfig('ch_de', [
            Store::XML_PATH_SECURE_IN_FRONTEND => '1',
            Store::XML_PATH_UNSECURE_BASE_LINK_URL => 'http://ch.example.test/',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://ch.example.test/',
        ]);
        $this->setStoreConfig('ch_fr', [
            Store::XML_PATH_SECURE_IN_FRONTEND => '0',
            Store::XML_PATH_UNSECURE_BASE_LINK_URL => 'http://ch.example.test/',
            Store::XML_PATH_SECURE_BASE_LINK_URL => 'https://ch.example.test/',
        ]);
        $product = $this->createProduct();

        $links = $this->links($product);

        self::assertStringStartsWith('https://ch.example.test/', $links[$this->storeId('ch_de')]);
        self::assertStringStartsWith('http://ch.example.test/', $links[$this->storeId('ch_fr')]);
        $this->assertEachLinkOpensTheProductPage($product);
    }

    public function testWithEachStoreViewsOwnUrlSuffixEachLinkOpensItsStoreView(): void
    {
        $this->setDefaultConfig(['catalog/seo/product_url_suffix' => '.html']);
        $this->setStoreConfig('ch_fr', ['catalog/seo/product_url_suffix' => '.htm']);
        $this->setStoreConfig('ch_de', ['catalog/seo/product_url_suffix' => '']);

        $this->assertEachLinkOpensTheProductPage($this->createProduct());
    }

    public function testWithAUrlKeyOfItsOwnAStoreViewsLinkOpensItsProductPage(): void
    {
        $product = $this->createProduct();
        $this->saveUrlKey($product, 'chaussures-en-soie', $this->storeId('ch_fr'));

        $this->assertEachLinkOpensTheProductPage($product);
    }

    public function testAfterTheUrlKeyChangesEachLinkOpensThePageNotTheRedirect(): void
    {
        $this->setDefaultConfig(['catalog/seo/save_rewrites_history' => '1']);
        $product = $this->createProduct();
        $this->saveUrlKey($product, 'silk-boots-renamed', Store::DEFAULT_STORE_ID);

        $this->assertEachLinkOpensTheProductPage($product);
    }

    public function testWithCategoryPathsInProductUrlsEachLinkOpensItsStoreView(): void
    {
        $this->setDefaultConfig([
            'catalog/seo/product_use_categories' => '1',
            'catalog/seo/generate_category_product_rewrites' => '1',
        ]);
        $category = $this->apply(CategoryFixture::class, []);

        $this->assertEachLinkOpensTheProductPage($this->createProduct(['category_ids' => [$category->getId()]]));
    }

    public function testAStoreViewWithoutAUrlRewriteForTheProductOpensTheProductRoute(): void
    {
        $product = $this->createProduct();
        $this->get(UrlPersistInterface::class)->deleteByData([
            UrlRewrite::ENTITY_ID => (int) $product->getId(),
            UrlRewrite::ENTITY_TYPE => 'product',
            UrlRewrite::STORE_ID => $this->storeId('ch_fr'),
        ]);

        $links = $this->links($product);
        self::assertStringContainsString('catalog/product/view/id/', $links[$this->storeId('ch_fr')]);
        $this->assertEachLinkOpensTheProductPage($product);
    }

    private function assertEachLinkOpensTheProductPage(ProductInterface $product): void
    {
        $links = $this->links($product);
        self::assertCount(
            count($this->storeManager()->getWebsite(1)->getStoreIds()) + 2,
            $links,
            'The product should be offered in every store view of its two websites.'
        );

        foreach ($links as $storeId => $href) {
            $this->open($href);

            $storeCode = $this->storeManager()->getStore($storeId)->getCode();
            self::assertTrue($this->request()->isDispatched(), "{$href} for {$storeCode} reached no page.");
            $code = $this->response()->getHttpResponseCode();
            $location = $this->response()->getHeader('Location');
            self::assertSame(
                200,
                $code,
                "{$href} for {$storeCode} answers {$code}"
                . ($location instanceof HeaderInterface ? ', to ' . $location->getFieldValue() : '')
            );
            $shown = $this->get(Registry::class)->registry('current_product');
            self::assertInstanceOf(ProductInterface::class, $shown, "{$href} for {$storeCode} is not a product page.");
            self::assertSame((int) $product->getId(), (int) $shown->getId(), "{$href} shows another product.");
            self::assertSame(
                $storeCode,
                $this->storeManager()->getStore()->getCode(),
                "{$href} opens another store view."
            );
        }
    }

    /**
     * @return string[] link keyed by store id
     */
    private function links(ProductInterface $product): array
    {
        $stores = $this->get(PreviewableStoreViews::class)->get($product);

        return array_filter($this->get(ProductPreviewUrlInterface::class)->getUrls($product, $stores));
    }

    /**
     * A path through index.php gets index.php as its base URL, as PHP's script name gives it. The application
     * writes into one shared response, so it is emptied first, or the last link's page would still be there.
     */
    private function open(string $href): void
    {
        $this->resetRequest();
        $this->response()->clearHeaders()->clearBody()->setHttpResponseCode(200);
        $registry = $this->get(Registry::class);
        $registry->unregister('current_product');
        $registry->unregister('product');

        $parts = parse_url($href);
        self::assertIsArray($parts, "{$href} is not a URL.");
        $request = $this->request();
        $request->getServer()->set('HTTPS', ($parts['scheme'] ?? 'http') === 'https' ? 'on' : 'off');
        if (str_starts_with($parts['path'] ?? '', '/index.php/')) {
            $request->setBaseUrl('/index.php');
        }
        parse_str($parts['query'] ?? '', $query);
        foreach ($query as $name => $value) {
            $request->setQueryValue((string) $name, $value);
        }

        $storeCode = $this->storeServingHostAlone($href);
        if ($storeCode === null) {
            $this->storeManager()->reinitStores();
        } else {
            $this->storeManager()->setCurrentStore($storeCode);
        }

        $this->dispatch(($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : ''));
    }

    private function storeServingHostAlone(string $href): ?string
    {
        $host = parse_url($href, PHP_URL_HOST);
        $codes = [];
        foreach ($this->storeManager()->getStores() as $store) {
            self::assertInstanceOf(Store::class, $store);
            $baseUrl = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isFrontUrlSecure());
            if (parse_url($baseUrl, PHP_URL_HOST) === $host) {
                $codes[] = (string) $store->getCode();
            }
        }

        return count($codes) === 1 ? $codes[0] : null;
    }

    private function setScriptFilenameToPubIndex(): void
    {
        $root = $this->get(DirectoryList::class)->getRoot();
        $this->request()->getServer()->set('SCRIPT_FILENAME', $root . '/pub/index.php');
    }

    private function setStoreBaseUrl(string $storeFixture, string $baseUrl): void
    {
        $this->setStoreConfig($storeFixture, [
            Store::XML_PATH_UNSECURE_BASE_LINK_URL => $baseUrl,
            Store::XML_PATH_SECURE_BASE_LINK_URL => $baseUrl,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createProduct(array $data = []): ProductInterface
    {
        $switzerland = DataFixtureStorageManager::getStorage()->get('switzerland');
        self::assertNotNull($switzerland);
        $product = $this->apply(ProductFixture::class, $data + ['website_ids' => [1, (int) $switzerland->getId()]]);

        return $this->productRepository()->get((string) $product->getData('sku'), false, Store::DEFAULT_STORE_ID, true);
    }

    /**
     * @param class-string<RevertibleDataFixtureInterface> $fixtureClass
     * @param array<string, mixed> $data
     */
    private function apply(string $fixtureClass, array $data): DataObject
    {
        $fixture = $this->_objectManager->create($fixtureClass);
        self::assertInstanceOf(RevertibleDataFixtureInterface::class, $fixture);
        $result = $fixture->apply($data);
        self::assertInstanceOf(DataObject::class, $result);
        $this->cleanUp[] = fn () => $fixture->revert($result);

        return $result;
    }

    private function saveUrlKey(ProductInterface $product, string $urlKey, int $storeId): void
    {
        $scoped = $this->productRepository()->get($product->getSku(), true, $storeId, true);
        self::assertInstanceOf(Product::class, $scoped);
        $scoped->setUrlKey($urlKey);
        $scoped->setData('save_rewrites_history', true);
        $this->productRepository()->save($scoped);
    }

    private function productRepository(): ProductRepositoryInterface
    {
        return $this->get(ProductRepositoryInterface::class);
    }

    private function storeManager(): StoreManagerInterface
    {
        return $this->get(StoreManagerInterface::class);
    }

    private function storeId(string $storeFixture): int
    {
        $store = DataFixtureStorageManager::getStorage()->get($storeFixture);
        self::assertNotNull($store, "No fixture named {$storeFixture}.");

        return (int) $store->getId();
    }

    /**
     * @param array<string, string> $values value by config path
     */
    private function setStoreConfig(string $storeFixture, array $values): void
    {
        $storeId = $this->storeId($storeFixture);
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
        $this->storeManager()->reinitStores();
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

    private function request(): TestRequest
    {
        $request = $this->getRequest();
        self::assertInstanceOf(TestRequest::class, $request);

        return $request;
    }

    private function response(): TestResponse
    {
        $response = $this->getResponse();
        self::assertInstanceOf(TestResponse::class, $response);

        return $response;
    }
}
