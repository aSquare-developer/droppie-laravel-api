import { expect, test } from '@playwright/test';
import { resetDatabase, signIn } from './support/app.js';

// Google is faked at the app's own endpoints: these tests cover the JavaScript, the PHP side has
// its own tests with faked Google responses.
const suggestions = [
    { place_id: 'place-tartu-1', description: 'Tartu mnt 1, Tallinn, Estonia', main_text: 'Tartu mnt 1', secondary_text: 'Tallinn, Estonia', source: 'history' },
    { place_id: 'place-tartu-2', description: 'Tartu mnt 2, Tallinn, Estonia', main_text: 'Tartu mnt 2', secondary_text: 'Tallinn, Estonia', source: 'google' },
];

test.beforeEach(async ({ page }) => {
    resetDatabase();
});

test('address autocomplete shows suggestions and marks the chosen address valid', async ({ page }) => {
    const lookups = [];
    let validated = null;

    await page.route('**/addresses/autocomplete**', (route) => {
        lookups.push(new URL(route.request().url()).searchParams);
        return route.fulfill({ json: { data: suggestions } });
    });
    await page.route('**/addresses/validate', (route) => {
        validated = route.request().postDataJSON();
        return route.fulfill({ json: { data: { place_id: 'place-tartu-1', formatted_address: 'Tartu mnt 1, 10115 Tallinn, Estonia' } } });
    });

    await signIn(page);
    const from = page.locator('[data-address-input="start"]');
    const list = page.locator('[data-address-suggestions="start"]');

    await from.pressSequentially('Tartu');
    await expect(list).toBeVisible();
    await expect(list.getByRole('button')).toHaveCount(2);
    await expect(list.getByRole('button').first()).toContainText('Recent');
    await expect(page.locator('[data-address-hint="start"]')).toHaveText('Select the exact match.');

    const lookup = lookups.at(-1);
    expect(lookup.get('input')).toBe('Tartu');
    expect(lookup.get('session_token')).toBeTruthy();

    await list.getByRole('button').first().click();

    await expect(from).toHaveValue('Tartu mnt 1, 10115 Tallinn, Estonia');
    await expect(from).toHaveAttribute('data-address-state', 'valid');
    await expect(page.locator('[data-address-place-id="start"]')).toHaveValue('place-tartu-1');
    await expect(list).toBeHidden();
    expect(validated).toEqual({ place_id: 'place-tartu-1', session_token: lookup.get('session_token') });
});

test('the route form is not sent without addresses chosen from the suggestions', async ({ page }) => {
    await page.route('**/addresses/autocomplete**', (route) => route.fulfill({ json: { data: [] } }));
    await signIn(page);

    await page.locator('[data-address-input="start"]').fill('Somewhere');
    await page.locator('[data-address-input="end"]').fill('Elsewhere');
    await page.getByRole('button', { name: 'Add route' }).click();

    await expect(page.locator('[data-address-hint="end"]')).toHaveText('Select an exact address from the suggestions.');
    await expect(page.locator('[data-address-input="end"]')).toHaveAttribute('aria-invalid', '');
    await expect(page).toHaveURL(/\/dashboard$/);
});
