import { expect, test } from './test';
import { print, session } from './people';

test.describe('a viewer', () => {
    test.use({ storageState: session('viewer') });

    test('reads everything and changes nothing', async ({ page }) => {
        await page.goto(`${print}/invoices/4`);
        await expect(page.getByRole('heading', { level: 1 })).toContainText('INV-');
        await expect(page.getByRole('link', { name: 'Record payment' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Create link' })).toHaveCount(0);

        // Hiding a button is not protection: the address itself answers 403.
        const response = await page.goto(`${print}/payments/create`);
        expect(response?.status()).toBe(403);
        await expect(page.getByRole('heading', { name: 'You cannot open this page' })).toBeVisible();
    });

    test('does not learn that another company exists', async ({ page }) => {
        const other = await page.goto('/c/maisternia-dub');
        expect(other?.status()).toBe(404);
        const none = await page.goto('/c/no-such-company');
        expect(none?.status()).toBe(404);
    });
});

test.describe('a person in two companies', () => {
    test.use({ storageState: session('owner') });

    test('switches between them and between roles', async ({ page }) => {
        await page.goto(print);
        await page.getByRole('button', { name: /Company and account/ }).click();
        await page.getByRole('link', { name: 'Майстерня «Дуб»' }).click();
        await expect(page).toHaveURL(/maisternia-dub$/);
        await expect(page.getByText('Готель «Верховина»')).toBeVisible();
        await expect(page.getByText('Moss & Fern')).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'New invoice' })).toHaveCount(0);
    });
});
