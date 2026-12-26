import { expect, test } from '@playwright/test';
import { resetDatabase, signIn } from './support/app.js';

// Only "Recent" entries: they come from Google data as well, so the attribution must show.
const recentOnly = [
    { place_id: 'place-tartu-1', description: 'Tartu mnt 1, Tallinn, Estonia', main_text: 'Tartu mnt 1', secondary_text: 'Tallinn, Estonia', source: 'history' },
];

const GRAY = /GoogleMaps_Logo_Gray\.svg$/;
const WHITE = /GoogleMaps_Logo_White\.svg$/;

test.beforeEach(() => resetDatabase());

async function openSuggestions(page, field = 'start') {
    await page.route('**/addresses/autocomplete**', (route) => route.fulfill({ json: { data: recentOnly } }));
    await page.locator(`[data-address-input="${field}"]`).pressSequentially('Tartu');

    const box = page.locator(`[data-address-suggestions="${field}"]`);
    await expect(box.getByRole('button')).toHaveCount(1);

    return box;
}

/** The one logo that is shown, checked to be loaded, 18px high and not distorted. */
async function visibleLogo(box) {
    const logo = box.locator('[data-google-attribution] img:visible');
    await expect(logo).toHaveCount(1);
    await expect(logo).toHaveAttribute('alt', 'Google Maps');

    const size = await logo.evaluate((img) => ({
        loaded: img.complete && img.naturalWidth > 0,
        ratio: img.naturalWidth / img.naturalHeight,
        width: img.getBoundingClientRect().width,
        height: img.getBoundingClientRect().height,
    }));

    expect(size.loaded).toBe(true);
    expect(size.height).toBe(18);
    expect(size.width / size.height).toBeCloseTo(size.ratio, 2);

    return logo;
}

test('the suggestion box shows the Google Maps logo with its clear space, for From and To', async ({ page }) => {
    await signIn(page);

    for (const field of ['start', 'end']) {
        const box = await openSuggestions(page, field);
        const logo = await visibleLogo(box);
        await expect(logo).toBeInViewport();

        const space = await logo.evaluate((img) => {
            const outer = img.parentElement.getBoundingClientRect();
            const inner = img.getBoundingClientRect();
            return { left: inner.left - outer.left, right: outer.right - inner.right, top: inner.top - outer.top, bottom: outer.bottom - inner.bottom };
        });

        expect(space.left).toBeGreaterThanOrEqual(10);
        expect(space.right).toBeGreaterThanOrEqual(10);
        expect(space.top).toBeGreaterThanOrEqual(10);
        expect(space.bottom).toBeGreaterThanOrEqual(5);

        // Choosing nothing and leaving the field hides the box, logo included.
        await page.locator(`[data-address-input="${field}"]`).fill('');
        await expect(box).toBeHidden();
        await page.unrouteAll({ behavior: 'ignoreErrors' });
    }
});

test('the logo stays after the suggestions are rendered again', async ({ page }) => {
    await signIn(page);
    const box = await openSuggestions(page);
    await page.locator('[data-address-input="start"]').pressSequentially(' mnt');
    await expect(box.getByRole('button')).toHaveCount(1);
    await visibleLogo(box);
});

for (const [theme, scheme, expected] of [
    ['light', 'dark', GRAY],
    ['dark', 'light', WHITE],
    [null, 'light', GRAY],
    [null, 'dark', WHITE],
]) {
    const label = theme ? `${theme} theme (system ${scheme})` : `Auto with a ${scheme} system`;

    test(`the right logo variant shows in the ${label}`, async ({ page }) => {
        await page.emulateMedia({ colorScheme: scheme });
        if (theme) {
            await page.addInitScript((value) => localStorage.setItem('droppie-theme', value), theme);
        }

        await signIn(page);
        const box = await openSuggestions(page);
        const logo = await visibleLogo(box);

        await expect(logo).toHaveAttribute('src', expected);
    });
}
