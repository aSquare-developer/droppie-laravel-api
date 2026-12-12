import { defineConfig, devices } from '@playwright/test';
import { appEnv, BASE_URL, PORT } from './tests/Browser/support/env.js';

// Browser tests for resources/js/app.js. Needs a built frontend (npm run build), a .env with
// APP_KEY and a MariaDB database (droppie_test by default; see tests/Browser/support/env.js).
export default defineConfig({
    testDir: 'tests/Browser',
    // One database for all tests, so they run one after another.
    workers: 1,
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: BASE_URL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        // PHP's own server instead of artisan serve, which drops variables that are also in .env.
        // Laravel's router script serves from the current directory, like artisan serve does.
        command: `php -S 127.0.0.1:${PORT} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: 'public',
        url: `${BASE_URL}/up`,
        env: appEnv,
        reuseExistingServer: !process.env.CI,
        timeout: 30_000,
    },
});
