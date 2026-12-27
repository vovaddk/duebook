import { defineConfig, devices } from '@playwright/test';

const port = process.env.E2E_PORT ?? '4317';
// A second run on another port has its own database and results, so two can go side by side.
const output = `storage/framework/testing/e2e/${port}`;

export default defineConfig({
    testDir: 'e2e',
    outputDir: `${output}/playwright`,
    // One database and one PHP process: tests run one after another.
    workers: 1,
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: 0,
    timeout: process.env.CI ? 180_000 : 60_000,
    expect: { timeout: 10_000 },
    reporter: process.env.CI ? [['list'], ['html', { open: 'never', outputFolder: `${output}/report` }]] : [['list']],
    use: {
        ...devices['Desktop Chrome'],
        baseURL: `http://127.0.0.1:${port}`,
        actionTimeout: 10_000,
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
        // Lets a machine use a Chromium it already has instead of downloading the matching build.
        launchOptions: { executablePath: process.env.CHROMIUM_PATH },
        timezoneId: 'Europe/Kyiv',
        locale: 'en-GB',
    },
    projects: [
        { name: 'sign-in', testMatch: 'sign-in.setup.ts' },
        { name: 'app', testMatch: '*.spec.ts', testIgnore: 'screenshots.spec.ts', dependencies: ['sign-in'] },
        ...(process.env.SCREENSHOTS
            ? [{ name: 'screenshots', testMatch: 'screenshots.spec.ts', dependencies: ['sign-in'] }]
            : []),
    ],
    webServer: {
        command: 'node e2e/serve.mjs',
        url: `http://127.0.0.1:${port}/up`,
        timeout: process.env.CI ? 120_000 : 30_000,
        reuseExistingServer: false,
        stderr: 'pipe',
    },
});
