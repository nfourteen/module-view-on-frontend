import { expect, type Locator, type Page } from '@playwright/test';
import { openAdminDashboard } from './AdminDashboard';

/**
 * The admin product edit page, opened through Catalog > Products and the grid's keyword search, the
 * way a merchant finds a product. Admin URLs carry a per-route secret key, so a hand-built URL lands
 * on the dashboard instead.
 */
export class AdminProductEditPage {
    constructor(private readonly page: Page) {}

    async open(sku: string): Promise<void> {
        await openAdminDashboard(this.page);
        await this.page.locator('#menu-magento-catalog-catalog > a').click();
        await this.page.locator('[data-ui-id="menu-magento-catalog-catalog-products"] a').click();
        await this.page.waitForLoadState('networkidle');

        const search = this.page.getByRole('textbox', { name: 'Search by keyword' }).filter({ visible: true });
        await search.fill(sku);
        await search.press('Enter');

        const row = this.page.locator('.data-grid tbody tr', { hasText: sku });
        await expect(row).toHaveCount(1);
        await row.getByRole('link', { name: 'Edit' }).click();
        await this.page.waitForLoadState('networkidle');
        await expect(this.buttonBar()).toBeVisible();
    }

    async openNew(): Promise<void> {
        await openAdminDashboard(this.page);
        await this.page.locator('#menu-magento-catalog-catalog > a').click();
        await this.page.locator('[data-ui-id="menu-magento-catalog-catalog-products"] a').click();
        await this.page.waitForLoadState('networkidle');
        await this.page.locator('#add_new_product-button').click();
        await this.page.waitForLoadState('networkidle');
        await expect(this.buttonBar()).toBeVisible();
    }

    viewOnFrontend(): Locator {
        return this.buttonBar().locator('.view-on-frontend');
    }

    viewOnFrontendButton(): Locator {
        return this.buttonBar().getByRole('button', { name: 'View On Frontend', exact: true });
    }

    /**
     * The split button's arrow, which opens the list of store views.
     */
    viewOnFrontendOptions(): Locator {
        return this.buttonBar().getByRole('button', { name: 'View On Frontend options', exact: true });
    }

    viewOnFrontendList(): Locator {
        return this.buttonBar().locator('.view-on-frontend .dropdown-menu');
    }

    viewOnFrontendEmpty(): Locator {
        return this.viewOnFrontendList().locator('.view-on-frontend-empty');
    }

    disabledStoreView(name: string): Locator {
        return this.viewOnFrontendList().locator('.view-on-frontend-store._unavailable', { hasText: name });
    }

    backButton(): Locator {
        return this.buttonBar().locator('#back');
    }

    saveButton(): Locator {
        return this.buttonBar().locator('#save-button');
    }

    addAttributeButton(): Locator {
        return this.buttonBar().locator('#addAttribute');
    }

    /**
     * The page's own button bar. The page's modals each have a bar of their own.
     */
    private buttonBar(): Locator {
        return this.page.locator('.page-actions-buttons', { has: this.page.locator('#back') });
    }
}
