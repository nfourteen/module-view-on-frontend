import { defineConfig, devices } from '@playwright/test';
import fs from 'fs';
import path from 'path';

loadLocalSettings(path.resolve(__dirname, '.env'));

export default defineConfig({
    testDir: './tests/',
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    workers: 1,

    reporter: process.env.CI
        ? [['html', { open: 'never' }], ['list'], ['junit', { outputFile: './test-results/junit-report.xml' }]]
        : [['list'], ['html', { open: 'never' }]],

    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL || 'http://localhost/',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        ignoreHTTPSErrors: true,
    },

    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
});

/**
 * Reads `KEY=value` lines from the suite's own `.env`, which git ignores, for the store's URL and the
 * admin's path and credentials. A variable already set in the environment wins.
 */
function loadLocalSettings(file: string): void {
    if (!fs.existsSync(file)) {
        return;
    }
    for (const line of fs.readFileSync(file, 'utf8').split('\n')) {
        const match = /^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*?)\s*$/.exec(line);
        if (match && process.env[match[1]] === undefined) {
            process.env[match[1]] = match[2].replace(/^(['"])(.*)\1$/, '$2');
        }
    }
}
