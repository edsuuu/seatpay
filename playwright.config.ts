import { randomBytes } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { defineConfig } from '@playwright/test';

const port = process.env.E2E_PORT ?? '4362';
process.env.E2E_APP_KEY ??= `base64:${randomBytes(32).toString('base64')}`;

const firefoxHome = fileURLToPath(new URL('storage/framework/testing/firefox-home', import.meta.url));
for (const folder of ['Downloads', 'Library/Application Support', 'Library/Caches']) {
    mkdirSync(`${firefoxHome}/${folder}`, { recursive: true });
}

const server = {
    reuseExistingServer: false,
    gracefulShutdown: { signal: 'SIGTERM', timeout: 10_000 },
    timeout: 60_000,
    stdout: 'ignore',
    stderr: 'pipe',
} as const;

export default defineConfig({
    testDir: 'tests/e2e',
    testIgnore: 'media/**',
    outputDir: 'test-results',
    workers: 1,
    timeout: 120_000,
    expect: { timeout: 15_000 },
    forbidOnly: process.env.CI !== undefined,
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        headless: true,
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        trace: 'retain-on-failure',
    },
    projects: [
        { name: 'chromium', use: { browserName: 'chromium' } },
        {
            name: 'firefox',
            retries: process.env.CI === undefined ? 0 : 1,
            use: {
                browserName: 'firefox',
                launchOptions: { env: { ...process.env, HOME: firefoxHome, CFFIXED_USER_HOME: firefoxHome } as Record<string, string> },
            },
        },
        { name: 'webkit', use: { browserName: 'webkit' } },
        { name: 'shots', testDir: 'tests/e2e/media', testMatch: 'shots.spec.ts', testIgnore: [], use: { browserName: 'chromium' } },
        { name: 'record', testDir: 'tests/e2e/media', testMatch: 'record.spec.ts', testIgnore: [], timeout: 300_000, use: { browserName: 'chromium' } },
    ],
    webServer: [
        { ...server, command: `node tests/e2e/support/server.ts ${port}`, url: `http://127.0.0.1:${port}/up` },
        { ...server, command: 'php -S 127.0.0.1:4367 -t site', url: 'http://127.0.0.1:4367/', stderr: 'ignore' },
    ],
});
