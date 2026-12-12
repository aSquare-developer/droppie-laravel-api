import { execFileSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { appEnv } from './env.js';

export const USER = { email: 'browser@example.com', password: 'droppie-browser-2026' };

export function artisan(...args) {
    return execFileSync('php', ['artisan', ...args], { env: appEnv, encoding: 'utf8' });
}

/** A fresh database with the BrowserTestSeeder data (see that class). */
export function resetDatabase() {
    artisan('migrate:fresh', '--seed', '--seeder=Database\\Seeders\\BrowserTestSeeder', '--force', '--no-interaction');
}

/** What the queue worker does when Google answers: the queued route gets its distance. */
export function finishQueuedRoute(distanceKm) {
    artisan('tinker', `--execute=App\\Models\\Route::where('distance_status', 'pending')->update(['distance_status' => 'completed', 'distance_km' => ${Number(distanceKm)}]);`);
}

export async function signIn(page) {
    await page.goto('/login');
    await page.getByLabel('Email').fill(USER.email);
    await page.getByLabel('Password').fill(USER.password);
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).toHaveURL(/\/dashboard/);
}
