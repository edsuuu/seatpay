import { type BrowserContext, expect, type Page, test as base } from '@playwright/test';
import { Camera } from './camera';
import { Watcher } from './watcher';

type Fixtures = {
    camera: Camera;
    device: (width: number) => Promise<Page>;
    signIn: (email: string) => Promise<Page>;
};

export const SAMPLE_PASSWORD = 'boteco-de-teste';

export const test = base.extend<Fixtures>({
    camera: async ({}, use, testInfo) => {
        await use(new Camera(testInfo));
    },
    device: async ({ browser }, use) => {
        const watcher = new Watcher();
        const contexts: BrowserContext[] = [];

        await use(async (width) => {
            const context = await browser.newContext({ viewport: { width, height: 900 } });
            contexts.push(context);
            await watcher.watch(context);

            return context.newPage();
        });

        await Promise.all(contexts.map((context) => context.close()));
        expect(watcher.violations(), 'no CSP violation and no console error').toEqual([]);
    },
    signIn: async ({ device }, use) => {
        await use(async (email) => {
            const page = await device(1024);
            await page.goto('/entrar');
            await page.getByLabel('E-mail').fill(email);
            await page.getByLabel('Senha').fill(SAMPLE_PASSWORD);
            await page.getByRole('button', { name: 'Entrar' }).click();
            await expect(page.getByRole('button', { name: 'Sair' })).toBeVisible();

            return page;
        });
    },
});

export { expect };
