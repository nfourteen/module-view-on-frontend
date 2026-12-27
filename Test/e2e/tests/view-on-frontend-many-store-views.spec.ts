import { errors } from '@playwright/test';
import { AdminProductEditPage } from '../support/AdminProductEditPage';
import { expect, test } from '../support/fixtures';

/**
 * A product in two websites, the second with several store views. Its edit page shows the split
 * button, whose list names every store view under its website and opens the one an admin picks.
 */
test.describe('View On Frontend, several store views', () => {
    // A short window, so the second website's store views make the list taller than 60% of it.
    test.use({ viewport: { width: 1280, height: 500 } });

    test('an admin opens the product in a store view picked from the list', {
        annotation: [
            { type: 'feature', description: 'view-on-frontend' },
            { type: 'journey', description: 'A2' },
            { type: 'rule', description: 'R6' },
            { type: 'rule', description: 'R17' },
        ],
    }, async ({ page, context, manyStoreViewsProduct: product }) => {
        const editPage = new AdminProductEditPage(page);
        await editPage.open(product.sku);

        await editPage.viewOnFrontendOptions().click();
        const list = editPage.viewOnFrontendList();
        await expect(list).toBeVisible();

        await expect(list.locator('.view-on-frontend-website')).toHaveText(['Main Website', product.website.name]);
        const heading = list.locator('.view-on-frontend-website').first();
        await heading.hover();
        await expect.poll(() => heading.evaluate((element) => element.getAnimations().length)).toBe(0);
        expect(
            await heading.evaluate((element) => getComputedStyle(element).backgroundColor),
            'A website heading looks clickable.'
        ).toBe('rgba(0, 0, 0, 0)');
        await expect(list.getByRole('link')).toHaveText([
            'Default Store View',
            ...product.website.storeViews
                .filter((storeView) => storeView.code !== product.hiddenStoreView.code)
                .map((storeView) => storeView.name),
        ]);

        const size = await list.evaluate((element) => ({
            shown: element.clientHeight,
            content: element.scrollHeight,
            limit: window.innerHeight * 0.6,
        }));
        expect(size.shown, 'The list grows past 60% of the window.').toBeLessThanOrEqual(Math.ceil(size.limit));
        expect(size.content, 'The list has nothing to scroll.').toBeGreaterThan(size.shown);

        const last = product.lastStoreView;
        const link = list.getByRole('link', { name: last.name, exact: true });
        await link.scrollIntoViewIfNeeded();
        await expect(link).toBeInViewport();

        const newTab = context.waitForEvent('page');
        await link.click();
        const storefront = await newTab;
        await storefront.waitForLoadState('domcontentloaded');

        // The product has its own name in that store view, so the title proves which store view served it.
        expect(new URL(storefront.url()).searchParams.get('___store')).toBe(last.code);
        await expect(storefront).toHaveTitle(new RegExp(product.lastStoreViewName));
        expect(
            await storefront.evaluate(() => window.opener),
            'The storefront tab could reach the admin window.'
        ).toBeNull();
    });

    test('a store view where the product has no page is listed greyed out with its reason', {
        annotation: [
            { type: 'feature', description: 'view-on-frontend' },
            { type: 'journey', description: 'A3' },
            { type: 'rule', description: 'R4' },
        ],
    }, async ({ page, context, manyStoreViewsProduct: product }, testInfo) => {
        const hidden = product.hiddenStoreView;
        const editPage = new AdminProductEditPage(page);
        await editPage.open(product.sku);

        await editPage.viewOnFrontendOptions().click();
        const entry = editPage.disabledStoreView(hidden.name);
        await entry.scrollIntoViewIfNeeded();
        await expect(entry).toBeVisible();

        await expect(entry.getByRole('link')).toHaveCount(0);
        await expect(entry.locator('[aria-disabled="true"]')).toContainText(hidden.name);
        const reason = entry.locator('.view-on-frontend-reason');
        await expect(reason).toHaveText('Product not visible');
        // The module's own styles in view/adminhtml/web/css/source/_module.less: @font-size__s and
        // @color-brownie for the reason, @color-gray40 for the name, and nothing that fades the entry.
        await expect(reason).toHaveCSS('font-size', '12px');
        await expect(reason).toHaveCSS('color', 'rgb(81, 73, 67)');
        await expect(entry.locator('[aria-disabled="true"]')).toHaveCSS('color', 'rgb(102, 102, 102)');
        await expect(entry).toHaveCSS('opacity', '1');
        await testInfo.attach('list with a disabled store view', {
            body: await editPage.viewOnFrontendList().screenshot(),
            contentType: 'image/png',
        });

        const opened = context.waitForEvent('page', { timeout: 1_000 }).then(
            () => true,
            (error: unknown) => {
                if (error instanceof errors.TimeoutError) {
                    return false;
                }
                throw error;
            }
        );
        await entry.click();
        expect(await opened, 'A disabled store view opened a tab.').toBe(false);
    });
});
