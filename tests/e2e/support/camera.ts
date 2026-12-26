import { expect, type Page, type TestInfo } from '@playwright/test';
import type { Watcher } from './watcher';

export class Camera {
    private static readonly WIDTHS = [320, 375, 768, 1024, 1440, 1920];
    private readonly testInfo: TestInfo;
    private readonly watcher: Watcher;
    private count = 0;

    constructor(testInfo: TestInfo, watcher: Watcher) {
        this.testInfo = testInfo;
        this.watcher = watcher;
    }

    async shoot(page: Page, name: string): Promise<void> {
        this.count++;
        const original = page.viewportSize();
        for (const width of Camera.WIDTHS) {
            await page.setViewportSize({ width, height: 900 });
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            expect(overflow, `${name} at ${width}px scrolls sideways`).toBeLessThanOrEqual(0);
            const file = `${String(this.count).padStart(2, '0')}-${name}-${width}.png`;
            await page.screenshot({ path: this.testInfo.outputPath('shots', file), fullPage: true });
            if (page.context().browser()?.browserType().name() === 'webkit') {
                this.watcher.discountWebkitScreenshot();
            }
        }
        if (original !== null) {
            await page.setViewportSize(original);
        }
    }
}
