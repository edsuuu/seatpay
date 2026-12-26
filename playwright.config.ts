import { mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { defineConfig } from '@playwright/test';

const port = process.env.E2E_PORT ?? '4362';

// O Firefox escreve na pasta pessoal; esta fica dentro do projeto e fora do Git.
const firefoxHome = fileURLToPath(new URL('storage/framework/testing/firefox-home', import.meta.url));
for (const folder of ['Downloads', 'Library/Application Support', 'Library/Caches']) {
    mkdirSync(`${firefoxHome}/${folder}`, { recursive: true });
}

export default defineConfig({
    testDir: 'tests/e2e',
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
            use: {
                browserName: 'firefox',
                launchOptions: { env: { ...process.env, HOME: firefoxHome, CFFIXED_USER_HOME: firefoxHome } as Record<string, string> },
            },
        },
        { name: 'webkit', use: { browserName: 'webkit' } },
    ],
    webServer: {
        command: `node tests/e2e/support/server.ts ${port}`,
        url: `http://127.0.0.1:${port}/up`,
        reuseExistingServer: false,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 10_000 },
        timeout: 60_000,
        stdout: 'ignore',
        stderr: 'pipe',
    },
});
