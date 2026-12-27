import { expect, type Page } from '@playwright/test';
import { adminFrontName } from './AdminSettings';

/**
 * Opens the admin dashboard, the starting point for every admin page in this suite.
 *
 * Magento_AdminAnalytics, in Magento Open Source and Mage-OS 4.2 alike, greets an admin with its "Allow
 * Adobe to collect usage data" modal until someone answers it. The modal covers the whole page and
 * swallows menu clicks. It is gone once answered or with the module disabled, so it is only answered
 * when it is actually there.
 */
export async function openAdminDashboard(page: Page): Promise<void> {
    await page.goto(adminFrontName(), { waitUntil: 'networkidle' });

    const notification = page.locator('.modal-popup.admin-usage-notification._show');
    if ((await notification.count()) === 0) {
        return;
    }

    await notification.getByRole('button', { name: "Don't Allow" }).click();
    await expect(notification).toBeHidden();
}
