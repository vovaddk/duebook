import { expect, test as setup } from '@playwright/test';
import { people, session } from './people';

for (const person of people) {
    setup(`sign in as ${person}`, async ({ page }) => {
        await page.goto('/login');
        await page.getByLabel('Email').fill(`${person}@duebook.test`);
        await page.getByLabel('Password').fill('password');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/c\//);
        await page.context().storageState({ path: session(person) });
    });
}
