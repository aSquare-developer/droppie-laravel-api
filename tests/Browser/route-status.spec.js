import { expect, test } from '@playwright/test';
import { finishQueuedRoute, resetDatabase, signIn } from './support/app.js';

test.beforeEach(async ({ page }) => {
    resetDatabase();
    // Autocomplete would ask Google while typing; an empty answer keeps the test offline.
    await page.route('**/addresses/autocomplete**', (route) => route.fulfill({ json: { data: [] } }));
});

test('a queued route finishing updates the page without losing what is typed in the form', async ({ page }) => {
    // A fake clock, so the 8 second polling interval passes at once.
    await page.clock.install();
    await signIn(page);

    const queued = page.locator('[data-route-card]', { hasText: 'Pärnu mnt 10, Tallinn' });
    const metrics = page.locator('[data-live-region="metrics"]');

    await expect(queued.locator('[data-route-status-label]')).toHaveText('Queued');
    await expect(queued.getByRole('button', { name: 'Delete' })).toBeDisabled();
    await expect(metrics).toContainText('In progress');
    await expect(metrics.locator('.metric-item', { hasText: 'In progress' }).locator('dd')).toHaveText('1');

    const from = page.locator('[data-address-input="start"]');
    await from.fill('Half typed address');
    await page.evaluate(() => { window.__notReloaded = true; });

    finishQueuedRoute(25.4);
    await page.clock.fastForward(8_000);

    await expect(queued.locator('[data-route-distance-label]')).toHaveText('25.4 km');
    await expect(queued.locator('[data-route-status-label]')).toHaveText('Completed');
    // Edit and Delete come from the refreshed list.
    await expect(queued.getByRole('button', { name: 'Delete' })).toBeEnabled();
    await expect(queued.getByRole('link', { name: 'Edit' })).toBeVisible();
    await expect(metrics.locator('.metric-item', { hasText: 'Kilometers' }).locator('dd')).toHaveText('35.4');
    await expect(metrics.locator('.metric-item', { hasText: 'In progress' }).locator('dd')).toHaveText('0');
    await expect(page.locator('[data-live-region="day-summary"]')).toContainText('35.4 km');

    await expect(from).toHaveValue('Half typed address');
    expect(await page.evaluate(() => window.__notReloaded)).toBe(true);
});

test('deleting a route asks first', async ({ page }) => {
    await signIn(page);
    const finished = page.locator('[data-route-card]', { hasText: 'Tartu mnt 1, Tallinn' });

    page.once('dialog', (dialog) => dialog.dismiss());
    await finished.getByRole('button', { name: 'Delete' }).click();
    await expect(finished).toBeVisible();

    page.once('dialog', (dialog) => {
        expect(dialog.message()).toBe('Delete this route?');
        dialog.accept();
    });
    await finished.getByRole('button', { name: 'Delete' }).click();
    await expect(page.locator('[data-route-card]', { hasText: 'Tartu mnt 1, Tallinn' })).toHaveCount(0);
});
