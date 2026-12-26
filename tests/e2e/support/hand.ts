import { expect, type Locator } from '@playwright/test';

export type Way = 'touch' | 'keyboard';

export class Hand {
    readonly way: Way;

    constructor(way: Way) {
        this.way = way;
    }

    async press(target: Locator, key = 'Enter'): Promise<void> {
        await expect(target).toBeVisible();
        if (this.way === 'touch') {
            await target.click();

            return;
        }
        await this.reach(target);
        await target.page().keyboard.press(key);
    }

    async write(target: Locator, text: string): Promise<void> {
        if (this.way === 'touch') {
            await target.fill(text);

            return;
        }
        await this.reach(target);
        await target.page().keyboard.press('ControlOrMeta+a');
        await target.page().keyboard.type(text);
    }

    async mark(target: Locator): Promise<void> {
        if (this.way === 'touch') {
            await target.check();
        } else {
            await this.reach(target);
            await target.page().keyboard.press('Space');
        }
        await expect(target).toBeChecked();
    }

    private async reach(target: Locator): Promise<void> {
        const page = target.page();
        for (let presses = 0; presses < 160; presses++) {
            if (await target.evaluate((element) => element === document.activeElement)) {
                return;
            }
            await page.keyboard.press('Tab');
        }
        throw new Error(`the keyboard never reached ${target.toString()}`);
    }
}
