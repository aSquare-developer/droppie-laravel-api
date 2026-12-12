import { expect, test } from '@playwright/test';
import { resetDatabase, signIn } from './support/app.js';

test.beforeEach(() => resetDatabase());

test('the theme toggle cycles Auto, Light, Dark and is remembered', async ({ page }) => {
    await signIn(page);
    const toggle = page.locator('[data-theme-toggle]');
    const html = page.locator('html');
    const stored = () => page.evaluate(() => localStorage.getItem('droppie-theme'));

    await expect(toggle).toHaveAccessibleName('Theme: follow system');
    await expect(html).not.toHaveAttribute('data-theme');

    await toggle.click();
    await expect(toggle).toHaveAccessibleName('Theme: light');
    await expect(html).toHaveAttribute('data-theme', 'light');
    expect(await stored()).toBe('light');

    await page.reload();
    await expect(html).toHaveAttribute('data-theme', 'light');
    await expect(toggle).toContainText('Light');

    await toggle.click();
    await expect(html).toHaveAttribute('data-theme', 'dark');
    await expect(toggle).toContainText('Dark');

    await toggle.click();
    await expect(html).not.toHaveAttribute('data-theme');
    await expect(toggle).toContainText('Auto');
    expect(await stored()).toBeNull();
});
