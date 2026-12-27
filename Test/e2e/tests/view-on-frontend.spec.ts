import type { Locator } from '@playwright/test';
import { AdminProductEditPage } from '../support/AdminProductEditPage';
import { expect, test } from '../support/fixtures';

/**
 * An admin editing a product opens its storefront page from the "View On Frontend" list. The product
 * here is in one store view.
 */
test.describe('View On Frontend, one store view', () => {
    test('an admin opens a product\'s storefront page from its edit page', {
        annotation: [{ type: 'feature', description: 'view-on-frontend' }, { type: 'journey', description: 'A1' }],
    }, async ({ page, context, oneStoreViewProduct: { sku, name } }) => {
        const editPage = new AdminProductEditPage(page);
        await editPage.open(sku);

        await editPage.viewOnFrontendButton().hover();
        await expect(editPage.viewOnFrontendList()).toBeVisible();
        const [main, arrow] = await editPage.viewOnFrontend().locator('> button').evaluateAll((halves) =>
            halves.map((half) => getComputedStyle(half).backgroundColor)
        );
        expect(arrow, 'The two halves of the button look like separate buttons.').toBe(main);
        expect(
            await editPage.viewOnFrontendOptions().evaluate((toggle) => getComputedStyle(toggle, '::after').transform),
            'The arrow does not turn while the list is open.'
        ).not.toBe('none');

        const newTab = context.waitForEvent('page');
        await editPage.viewOnFrontendList().getByRole('link', { name: 'Default Store View', exact: true }).click();
        const storefront = await newTab;
        await storefront.waitForLoadState('domcontentloaded');

        expect(new URL(storefront.url()).pathname).toContain(sku);
        await expect(storefront).toHaveTitle(new RegExp(name));
        expect(
            await storefront.evaluate(() => window.opener),
            'The storefront tab could reach the admin window.'
        ).toBeNull();
    });

    test('the button sits between Back and Add Attribute', {
        annotation: [{ type: 'feature', description: 'view-on-frontend' }, { type: 'rule', description: 'R17' }],
    }, async ({ page, oneStoreViewProduct: { sku } }) => {
        const editPage = new AdminProductEditPage(page);
        await editPage.open(sku);

        const back = await left(editPage.backButton());
        const viewOnFrontend = await left(editPage.viewOnFrontendButton());
        const addAttribute = await left(editPage.addAttributeButton());

        expect(viewOnFrontend).toBeGreaterThan(back);
        expect(viewOnFrontend).toBeLessThan(addAttribute);
    });

    test('the button cannot be used while the product saves', async ({ page, oneStoreViewProduct: { sku } }) => {
        const editPage = new AdminProductEditPage(page);
        await editPage.open(sku);
        await page.route(/catalog\/product\/(validate|save)/, () => {});

        await editPage.saveButton().click();
        await expect(page.locator('.loading-mask').first()).toBeVisible();

        expect(await covered(editPage.addAttributeButton()), 'Add Attribute is not under the save spinner.').toBe(true);
        expect(await covered(editPage.viewOnFrontendButton()), 'The button is above the save spinner.').toBe(true);
    });

    test('a product not saved yet lists why it has no page', {
        annotation: [
            { type: 'feature', description: 'view-on-frontend' },
            { type: 'journey', description: 'A4' },
            { type: 'rule', description: 'R2' },
        ],
    }, async ({ page }, testInfo) => {
        const editPage = new AdminProductEditPage(page);
        await editPage.openNew();

        await editPage.viewOnFrontendButton().click();
        await expect(editPage.viewOnFrontendEmpty()).toHaveText('Save the product first');
        await expect(editPage.viewOnFrontendEmpty()).toBeVisible();
        await testInfo.attach('list for a new product', { body: await page.screenshot(), contentType: 'image/png' });
    });

    test('a product with a page in no store view lists each store view with its reason', {
        annotation: [
            { type: 'feature', description: 'view-on-frontend' },
            { type: 'journey', description: 'A5' },
            { type: 'rule', description: 'R1' },
        ],
    }, async ({ page, disabledProduct }, testInfo) => {
        const editPage = new AdminProductEditPage(page);
        await editPage.open(disabledProduct.sku);

        await editPage.viewOnFrontendButton().click();
        const entry = editPage.disabledStoreView('Default Store View');
        await expect(entry).toBeVisible();
        await expect(entry.locator('.view-on-frontend-reason')).toHaveText('Product disabled');
        await expect(editPage.viewOnFrontendList().getByRole('link')).toHaveCount(0);
        await testInfo.attach('list for a disabled product', { body: await page.screenshot(), contentType: 'image/png' });
    });
});

/**
 * Where a button starts on screen. The bar orders its buttons with flexbox, so the DOM order alone
 * does not show where an admin sees them.
 */
async function left(button: Locator): Promise<number> {
    await expect(button).toBeVisible();
    const box = await button.boundingBox();
    expect(box).not.toBeNull();

    return box!.x;
}

/**
 * Whether something else on the page is on top of the button's centre, so a click reaches that instead.
 */
async function covered(button: Locator): Promise<boolean> {
    return button.evaluate((element) => {
        const box = element.getBoundingClientRect();

        return !element.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
    });
}
