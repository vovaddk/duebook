import { check, expect, test } from './test';
import { print, session } from './people';

const pages = [
    print,
    `${print}/invoices`,
    `${print}/invoices/create`,
    `${print}/invoices/4`,
    `${print}/invoices/4/credit`,
    // A credit note, a draft and its form.
    `${print}/invoices/6`,
    `${print}/invoices/13`,
    `${print}/invoices/13/edit`,
    `${print}/customers`,
    `${print}/customers/create`,
    `${print}/customers/5`,
    `${print}/payments`,
    `${print}/payments/create`,
    `${print}/payments/1`,
    `${print}/bank`,
    `${print}/reminders`,
    `${print}/activity`,
    `${print}/settings`,
    `${print}/team`,
    '/profile',
    '/companies/create',
];

// The accountant's language is Ukrainian, the owner's is English.
for (const [person, width] of [
    ['owner', 1360],
    ['owner', 320],
    ['accountant', 390],
] as const) {
    test.describe(`${person} at ${width}px`, () => {
        test.use({ storageState: session(person), viewport: { width, height: 900 } });

        test('every page passes axe and fits the screen', async ({ page }) => {
            for (const path of pages) {
                const response = await page.goto(path);
                const ownersOnly = person === 'accountant' && /settings|team/.test(path);
                expect(response?.status(), path).toBe(ownersOnly ? 403 : 200);
                await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
                await check(page, path);
            }
        });
    });
}

test.describe('open menus and dialogs', () => {
    test.use({ storageState: session('owner'), viewport: { width: 390, height: 844 } });

    test('pass axe too', async ({ page }) => {
        await page.goto(`${print}/payments/1`);
        await page.getByRole('button', { name: 'Menu' }).click();
        await expect(page.getByRole('link', { name: 'Reminders' })).toBeVisible();
        await check(page, 'menu');
        await page.keyboard.press('Escape');
        await page.getByRole('button', { name: /Company and account/ }).click();
        await check(page, 'account menu');
        await page.keyboard.press('Escape');
        await page.getByRole('button', { name: 'Refund' }).click();
        await check(page, 'dialog');
    });
});

test.describe('without signing in', () => {
    for (const path of ['/login', '/register', '/forgot-password', '/no-such-page']) {
        test(`${path} passes axe`, async ({ page }) => {
            await page.goto(path);
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await check(page, path);
        });
    }

    test('the language can be changed', async ({ page }) => {
        await page.goto('/login');
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
        await page.getByRole('button', { name: 'Українська' }).click();
        await expect(page.locator('html')).toHaveAttribute('lang', 'uk');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Увійти');
    });
});
