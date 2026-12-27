import {
    expect,
    test as base,
    type Browser,
    type BrowserContext,
    type FullProject,
    type Page,
} from '@playwright/test';
import { openAdminDashboard } from './AdminDashboard';
import { adminFrontName, adminPassword, adminUser } from './AdminSettings';
import { AdminStores } from './AdminStores';
import { CatalogFixture, type Product } from './CatalogFixture';
import { MagentoRest } from './MagentoRest';
import { RUN_SUFFIX } from './names';

type AdminSession = Awaited<ReturnType<BrowserContext['storageState']>>;

export interface StoreView {
    name: string;
    code: string;
    sortOrder: number;
}

/**
 * A website besides the main one, with one store and its store views.
 */
export interface SecondWebsite {
    id: number;
    name: string;
    code: string;
    storeViews: StoreView[];
}

/**
 * A product in the main website and the second one, so its list has many store views.
 */
export interface ManyStoreViewsProduct extends Product {
    website: SecondWebsite;
    /** The store view where the product is not visible, so the list greys it out. */
    hiddenStoreView: StoreView;
    /** The last store view, where the product has a name of its own. */
    lastStoreView: StoreView;
    lastStoreViewName: string;
}

interface WorkerFixtures {
    rest: MagentoRest;
    adminSession: AdminSession;
    secondWebsite: SecondWebsite;
}

interface TestFixtures {
    catalog: CatalogFixture;
    oneStoreViewProduct: Product;
    manyStoreViewsProduct: ManyStoreViewsProduct;
    disabledProduct: Product;
}

/**
 * Each test makes the products it opens and removes them when it ends, pass or fail. What is slow to
 * make is made once per worker: the REST token, the admin's sign-in, and the second website with its
 * store views, which only the tests that ask for it make.
 */
export const test = base.extend<TestFixtures, WorkerFixtures>({
    rest: [async ({}, use, worker) => {
        const rest = await MagentoRest.signIn(worker.project.use.baseURL!);
        try {
            await use(rest);
        } finally {
            await rest.dispose();
        }
    }, { scope: 'worker' }],

    /**
     * Signs the admin in once per worker. Magento's admin login is rate limited and its form key
     * rotates, so signing in per test is slow and fails for reasons unrelated to the button. The
     * session stays in memory and the admin is signed out when the worker ends.
     */
    adminSession: [async ({ browser }, use, worker) => {
        const session = await withAdminPage(browser, worker.project.use, undefined, async (page) => {
            await page.goto(adminFrontName(), { waitUntil: 'networkidle' });
            await page.fill('#username', adminUser());
            await page.fill('#login', adminPassword());
            await page.click('.action-login');
            await page.waitForLoadState('networkidle');
            if (await page.locator('#username').count()) {
                throw new Error(`Admin login failed for "${adminUser()}". The suite cannot run without it.`);
            }

            return page.context().storageState();
        });
        try {
            await use(session);
        } finally {
            await withAdminPage(browser, worker.project.use, session, async (page) => {
                await openAdminDashboard(page);
                // The account menu opens on hover; its Sign Out link carries the admin's secret key.
                const signOut = await page.locator('.admin-user .account-signout').getAttribute('href');
                await page.goto(signOut!);
                await expect(page.locator('#username')).toBeVisible();
            });
        }
    }, { scope: 'worker' }],

    /**
     * A second website, its store and enough store views that the list must scroll inside itself on
     * the journeys' window, the way it does for a merchant with many store views. Magento's REST API
     * can read websites but not create them, so they are made through the admin's Stores pages. Each
     * new store view makes Magento rebuild its config, which is too slow to do per test. Deleting the
     * website deletes its store and store views.
     */
    secondWebsite: [async ({ browser, adminSession, rest }, use, worker) => {
        const code = `e2e_vof_${RUN_SUFFIX}`;
        const name = `E2E VoF Website ${RUN_SUFFIX}`;
        const storeName = `E2E VoF Store ${RUN_SUFFIX}`;
        const storeViews = Array.from({ length: 8 }, (_, i) => ({
            name: `E2E VoF Store View ${i + 1} ${RUN_SUFFIX}`,
            code: `${code}_sv${i + 1}`,
            sortOrder: (i + 1) * 10,
        }));
        const websiteId = async (): Promise<number | undefined> =>
            ((await rest.get<{ id: number; code: string }[]>('store/websites')) ?? [])
                .find((website) => website.code === code)?.id;

        try {
            const id = await withAdminPage(browser, worker.project.use, adminSession, async (page) => {
                const stores = new AdminStores(page);
                // After Main Website, at sort order 0, whatever the two names.
                await stores.createWebsite(name, code, 10);
                await stores.createStore(name, storeName, `${code}_store`);
                for (const storeView of storeViews) {
                    await stores.createStoreView(storeName, storeView.name, storeView.code, storeView.sortOrder);
                }

                return websiteId();
            });
            if (id === undefined) {
                throw new Error(`The website "${code}" was saved but REST does not list it.`);
            }
            await use({ id, name, code, storeViews });
        } finally {
            if ((await websiteId()) !== undefined) {
                await withAdminPage(browser, worker.project.use, adminSession, (page) =>
                    new AdminStores(page).delete(name, 'You deleted the website.'));
            }
        }
    }, { scope: 'worker', timeout: 300_000 }],

    storageState: async ({ adminSession }, use) => use(adminSession),

    /**
     * Fails the test on an uncaught JavaScript error in any of its pages, the admin's and the
     * storefront tabs it opens.
     */
    context: async ({ context }, use) => {
        const errors: string[] = [];
        context.on('weberror', (webError) => {
            const error = webError.error();
            // Chromium reports an aborted navigation animation when the next page has no view-transition opt-in.
            if (error.name === 'InvalidStateError' && error.message.startsWith('Transition was aborted')) {
                return;
            }
            errors.push(`${webError.page()?.url() ?? 'unknown page'}: ${error.message}`);
        });
        await use(context);
        expect(errors, 'JavaScript errors').toEqual([]);
    },

    catalog: [async ({ rest }, use) => {
        const catalog = new CatalogFixture(rest);
        try {
            await use(catalog);
        } finally {
            await catalog.removeAll();
        }
    }, { timeout: 60_000 }],

    /** In the main website only, so its list has one store view. */
    oneStoreViewProduct: [async ({ catalog }, use) => {
        await use(await catalog.createVisibleProduct('one-store-view', 'E2E VoF Silk Boots', [1]));
    }, { timeout: 60_000 }],

    manyStoreViewsProduct: [async ({ catalog, secondWebsite }, use) => {
        const product = await catalog.createVisibleProduct(
            'many-store-views',
            'E2E VoF Linen Shirt',
            [1, secondWebsite.id]
        );
        const hiddenStoreView = secondWebsite.storeViews[6];
        const lastStoreView = secondWebsite.storeViews[secondWebsite.storeViews.length - 1];
        const lastStoreViewName = 'E2E VoF Linen Shirt, store view 8';
        await catalog.renameInStoreView(product.sku, lastStoreView.code, lastStoreViewName);
        await catalog.hideInStoreView(product.sku, hiddenStoreView.code);
        await use({ ...product, website: secondWebsite, hiddenStoreView, lastStoreView, lastStoreViewName });
    }, { timeout: 60_000 }],

    disabledProduct: [async ({ catalog }, use) => {
        await use(await catalog.createVisibleProduct('disabled', 'E2E VoF Wool Scarf', [1], false));
    }, { timeout: 60_000 }],
});

export { expect };

/**
 * Runs `work` on a page of its own, closed afterwards, signed in when a session is given.
 *
 * The page takes the project's window size, not the current test's: Playwright gives a context
 * made in a fixture the options of the test that needs it, and the many store views tests use a
 * window too short to reach the admin's Stores menu.
 */
async function withAdminPage<T>(
    browser: Browser,
    project: FullProject['use'],
    storageState: AdminSession | undefined,
    work: (page: Page) => Promise<T>
): Promise<T> {
    const context = await browser.newContext({
        baseURL: project.baseURL,
        viewport: project.viewport,
        ignoreHTTPSErrors: true,
        storageState,
    });
    try {
        return await work(await context.newPage());
    } finally {
        await context.close();
    }
}
