import { expect, type Page } from '@playwright/test';
import { Door } from './door';
import { Environment } from './environment';
import type { Watcher } from './watcher';

export type Step = { fill?: [string, string]; click?: string; check?: string; open?: string; offline?: true; see?: string };

export type Screen = { name: string; scene: string; steps?: Step[] };

export class Stage {
    private readonly environment = new Environment(process.env.E2E_PORT ?? '4362');
    private readonly watcher: Watcher;

    constructor(watcher: Watcher) {
        this.watcher = watcher;
    }

    async open(page: Page, scene: string): Promise<void> {
        if (scene.startsWith('http')) {
            await page.goto(scene);
            await page.evaluate(() => document.fonts.ready);

            return;
        }
        const { path, cookie, staff } = this.environment.scene(scene);
        if (cookie !== null) {
            await page.context().addCookies([{ name: 'seatpay_guest', value: encodeURIComponent(cookie), url: `http://127.0.0.1:${this.environment.port}` }]);
        }
        if (staff !== undefined) {
            await new Door(page).enter(staff);
        }
        const response = await page.goto(path);
        const policy = response?.headers()['content-security-policy'] ?? '';
        expect(policy, `${scene} sends a policy`).toContain("script-src 'self'");
        expect(policy, `${scene} keeps scripts closed`).not.toMatch(/unsafe-(eval|inline)/);
        await page.evaluate(() => document.fonts.ready);
    }

    async play(page: Page, steps: Step[] = []): Promise<void> {
        for (const step of steps) {
            if (step.fill !== undefined) {
                await page.getByLabel(step.fill[0], { exact: true }).fill(step.fill[1]);
            }
            if (step.open !== undefined) {
                await page.locator('summary').filter({ hasText: step.open }).first().click();
            }
            if (step.check !== undefined) {
                await page.getByLabel(step.check).check();
            }
            if (step.click !== undefined) {
                await page.getByRole('button', { name: step.click }).first().click();
            }
            if (step.offline === true) {
                this.watcher.expectOffline();
                await page.context().setOffline(true);
            }
            if (step.see !== undefined) {
                await page.getByText(step.see).first().waitFor({ state: 'visible' });
            }
        }
    }
}
