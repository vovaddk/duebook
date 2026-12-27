import { expect, test } from './test';
import { print, session } from './people';

test.use({ storageState: session('owner') });

test('a statement is imported once and a person confirms the match', async ({ page }) => {
    await page.goto(`${print}/bank`);
    const file = page.getByLabel('CSV file from the bank');
    await file.setInputFiles('storage/app/demo-statement.csv');
    await page.getByRole('button', { name: 'Import' }).click();
    // One row is in the demo data already, one is an outgoing payment.
    await expect(page.getByText('3 added, 1 already known, 1 outgoing skipped')).toBeVisible();

    await file.setInputFiles('storage/app/demo-statement.csv');
    await page.getByRole('button', { name: 'Import' }).click();
    await expect(page.getByText('0 added, 4 already known, 1 outgoing skipped')).toBeVisible();

    const payment = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'ТОВ СОНЯХ' }) });
    await expect(payment).toContainText('Strong match');
    await payment.getByRole('button', { name: 'Confirm for INV-' }).first().click();
    await expect(page.getByText('Payment recorded.')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'ТОВ СОНЯХ' })).toHaveCount(0);

    await page.getByRole('link', { name: 'Matched' }).click();
    await expect(page.getByRole('heading', { name: 'ТОВ СОНЯХ' })).toBeVisible();
});

test('focus stays on the page when the used button is gone', async ({ page }) => {
    await page.goto(`${print}/bank`);
    const rows = page.getByRole('button', { name: 'Ignore' });
    const before = await rows.count();
    await rows.first().focus();
    await page.keyboard.press('Enter');
    await expect(rows).toHaveCount(before - 1);
    await expect(page.locator('body')).not.toBeFocused();
});
