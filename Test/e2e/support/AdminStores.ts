import { expect, type Page } from '@playwright/test';
import { openAdminDashboard } from './AdminDashboard';

/**
 * Stores > All Stores, used the way a merchant sets up another website. Magento's REST API can read
 * websites and store views but not create them, so the suite makes them through these pages.
 */
export class AdminStores {
    constructor(private readonly page: Page) {}

    async createWebsite(name: string, code: string, sortOrder: number): Promise<void> {
        await this.openAllStores();
        await this.page.locator('#add').click();
        await this.page.fill('#website_name', name);
        await this.page.fill('#website_code', code);
        await this.page.fill('#website_sort_order', String(sortOrder));
        await this.save('You saved the website.');
    }

    async createStore(websiteName: string, name: string, code: string): Promise<void> {
        await this.openAllStores();
        await this.page.locator('#add_group').click();
        await this.page.locator('#group_website_id').selectOption({ label: websiteName });
        await this.page.fill('#group_name', name);
        await this.page.fill('#group_code', code);
        await this.page.locator('#group_root_category_id').selectOption({ index: 1 });
        await this.save('You saved the store.');
    }

    async createStoreView(storeName: string, name: string, code: string, sortOrder: number): Promise<void> {
        await this.openAllStores();
        await this.page.locator('#add_store').click();
        await this.page.locator('#store_group_id').selectOption({ label: storeName });
        await this.page.fill('#store_name', name);
        await this.page.fill('#store_code', code);
        await this.page.locator('#store_is_active').selectOption({ label: 'Enabled' });
        await this.page.fill('#store_sort_order', String(sortOrder));
        await this.save('You saved the store view.');
    }

    /**
     * Deletes a website, store or store view by its name, with what it contains, without the database
     * backup Magento offers.
     */
    async delete(name: string, message: string): Promise<void> {
        await this.openAllStores();
        // The grid repeats a website's and a store's link on the row of each of their store views.
        await this.page.getByRole('link', { name, exact: true }).first().click();
        await this.page.waitForLoadState('networkidle');
        await this.page.locator('#delete').click();
        await this.page.waitForLoadState('networkidle');
        await this.page.locator('#store_create_backup').selectOption({ label: 'No' });
        await this.page.locator('#delete').click();
        await expect(this.page.locator('.message-success')).toContainText(message);
    }

    private async openAllStores(): Promise<void> {
        await openAdminDashboard(this.page);
        await this.page.locator('#menu-magento-backend-stores > a').click();
        await this.page.locator('[data-ui-id="menu-magento-backend-system-store"] a').click();
        await this.page.waitForLoadState('networkidle');
    }

    private async save(message: string): Promise<void> {
        await this.page.locator('#save').click();
        const confirm = this.page.locator('.modal-popup._show .action-accept');
        const success = this.page.locator('.message-success');
        await expect(confirm.or(success)).toBeVisible();
        if (await confirm.isVisible()) {
            await confirm.click();
        }
        await expect(success).toContainText(message);
    }
}
