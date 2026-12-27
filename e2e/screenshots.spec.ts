import { print, session } from './people';
import { test } from './test';

/** Pictures for the README, taken with `SCREENSHOTS=1 npx playwright test --project=screenshots`. */
const wide = { width: 1280, height: 860 };
const phone = { width: 390, height: 844 };

const shots = [
    { name: 'debts', path: print, person: 'owner', size: wide },
    { name: 'invoice', path: `${print}/invoices/4`, person: 'owner', size: wide },
    { name: 'draft', path: `${print}/invoices/13/edit`, person: 'owner', size: wide },
    { name: 'bank', path: `${print}/bank`, person: 'owner', size: wide },
    { name: 'phone', path: '/c/maisternia-dub', person: 'accountant', size: phone },
    { name: 'sign-in', path: '/login', person: null, size: wide },
] as const;

for (const { name, path, person, size } of shots) {
    test.describe(name, () => {
        test.use({
            storageState: person === null ? { cookies: [], origins: [] } : session(person),
            viewport: size,
        });

        test('screenshot', async ({ page }) => {
            await page.goto(path);
            await page.waitForLoadState('networkidle');
            await page.screenshot({ path: `docs/screenshots/${name}.png` });
        });
    });
}
