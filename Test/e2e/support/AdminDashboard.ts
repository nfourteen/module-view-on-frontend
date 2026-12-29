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
    await page.goto(await adminPath(page), { waitUntil: 'networkidle' });

    const notification = page.locator('.modal-popup.admin-usage-notification._show');
    if ((await notification.count()) === 0) {
        return;
    }

    await notification.getByRole('button', { name: "Don't Allow" }).click();
    await expect(notification).toBeHidden();
}

/**
 * Magento scopes the admin session cookie to the admin's own path, which is `/index.php/admin` on a store
 * without web server rewrites, such as the one graycore's CI installs. A page opened at any other path
 * gets no session and lands on the sign-in form.
 */
async function adminPath(page: Page): Promise<string> {
    const session = (await page.context().cookies()).find((cookie) => cookie.name === 'admin');

    return session?.path ?? adminFrontName();
}
