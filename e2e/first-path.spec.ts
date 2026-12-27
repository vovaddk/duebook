import { check, expect, test } from './test';
import { print, session } from './people';

test.use({ storageState: session('owner') });

test('from a new customer to a paid invoice', async ({ page, browser }) => {
    await page.goto(`${print}/customers/create`);
    await page.getByLabel('Name', { exact: true }).fill('Кав’ярня «Ранок»');
    await page.getByRole('textbox', { name: 'Email' }).fill('ranok@example.com');
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Кав’ярня «Ранок»' })).toBeVisible();

    await page.getByRole('link', { name: 'New invoice' }).click();
    const first = page.getByRole('group', { name: 'Line 1' });
    await first.getByLabel('Description').fill('Меню, друк');
    await first.getByLabel('Quantity').fill('3');
    await first.getByLabel('Price').fill('19,99');
    await page.getByRole('button', { name: 'Add line' }).click();
    const second = page.getByRole('group', { name: 'Line 2' });
    await second.getByLabel('Description').fill('Design');
    await second.getByLabel('Quantity').fill('1.5');
    await second.getByLabel('Price').fill('40');
    await page.getByLabel('Discount, %').fill('10');

    // 59.97 + 60.00 = 119.97; less 12.00; tax 20% of 107.97 is 21.59.
    const totals = page.getByRole('region', { name: 'Totals' });
    await expect(totals).toContainText('€119.97');
    await expect(totals).toContainText('€21.59');
    await expect(totals).toContainText('€129.56');
    await page.getByRole('button', { name: 'Save draft' }).click();

    await page.getByRole('button', { name: 'Issue' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Issue' }).click();
    await expect(page.getByText('Invoice issued. It can no longer be edited.')).toBeVisible();
    const number = await page.getByRole('heading', { level: 1 }).innerText();
    expect(number).toMatch(/^INV-\d{4}-\d{4}$/);
    await expect(page.getByRole('link', { name: 'Edit', exact: true })).toHaveCount(0);

    const href = await page.getByRole('link', { name: 'Open PDF' }).getAttribute('href');
    const pdf = await page.request.get(href!);
    expect(pdf.headers()['content-type']).toContain('application/pdf');
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');

    const invoiceUrl = page.url();
    await page.getByRole('link', { name: 'Record payment' }).click();
    await expect(page.getByLabel('Amount, EUR')).toHaveValue('129.56');
    await page.getByLabel('Amount, EUR').fill('29.56');
    await page.getByRole('button', { name: 'Record payment' }).click();
    await expect(page.getByText('Payment recorded.')).toBeVisible();

    await page.goto(invoiceUrl);
    await expect(page.getByText('Partly paid')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Payments and corrections' })).toContainText('€100.00');

    await page.getByRole('button', { name: 'Create link' }).click();
    const link = await page.getByRole('textbox', { name: 'Link' }).inputValue();

    // The customer has no account and no session.
    const guest = await browser.newContext({ storageState: { cookies: [], origins: [] } });
    const guestPage = await guest.newPage();
    await guestPage.goto(link);
    await expect(guestPage.getByRole('heading', { level: 1 })).toContainText(number);
    await expect(guestPage.getByText('€100.00')).toBeVisible();
    await check(guestPage, 'public invoice');

    await page.getByRole('button', { name: 'Withdraw' }).click();
    await expect(page.getByText('Link withdrawn.')).toBeVisible();
    await guestPage.reload();
    await expect(guestPage.getByRole('heading', { name: 'This link no longer works' })).toBeVisible();
    await guest.close();
});

test('a wrong form says what is wrong and moves to the first problem', async ({ page }) => {
    await page.goto(`${print}/payments/create`);
    await page.getByRole('button', { name: 'Record payment' }).click();
    const customer = page.getByLabel('Customer');
    await expect(customer).toHaveAttribute('aria-invalid', 'true');
    await expect(customer).toBeFocused();
});

test('a dialog gives focus back to its button', async ({ page }) => {
    await page.goto(`${print}/payments/1`);
    const refund = page.getByRole('button', { name: 'Refund' });
    await refund.click();
    await expect(page.getByRole('dialog', { name: 'Record a refund' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(refund).toBeFocused();
});

test('a refund whose answer got lost is not paid twice', async ({ page }) => {
    await page.goto(`${print}/payments/create`);
    await page.getByLabel('Customer').selectOption({ index: 1 });
    await page.getByLabel('Amount, EUR').fill('9000');
    await page.getByRole('button', { name: 'Record payment' }).click();
    await expect(page.getByText('Payment recorded.')).toBeVisible();
    await page.getByRole('region', { name: 'Payments' }).getByRole('table').getByRole('link').first().click();
    await expect(page).toHaveURL(/payments\/\d+$/);

    const send = async () => {
        await page.getByRole('button', { name: 'Refund' }).click();
        const dialog = page.getByRole('dialog', { name: 'Record a refund' });
        await dialog.getByLabel('Amount, EUR').fill('100');
        await dialog.getByRole('button', { name: 'Refund' }).click();

        return dialog;
    };

    // The server gets the first request, but the browser never hears back.
    await page.route('**/refund', async (route) => {
        await route.fetch({ maxRedirects: 0 });
        await route.abort();
    });
    const dialog = await send();
    await expect(dialog.getByRole('alert')).toContainText('No answer came from the server.');
    await page.keyboard.press('Escape');
    await page.unroute('**/refund');

    await send();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Returned' }).getByRole('listitem')).toHaveCount(1);
});
