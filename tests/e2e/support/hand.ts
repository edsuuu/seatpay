import { expect, type Locator } from '@playwright/test';

export type Way = 'touch' | 'keyboard';

export class Hand {
    readonly way: Way;

    constructor(way: Way) {
        this.way = way;
    }

    async press(target: Locator, key = 'Enter'): Promise<void> {
        await expect(target).toBeVisible();
        await target.page().waitForLoadState();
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
        } else if ((await target.getAttribute('type')) === 'radio') {
            await this.steer(target);
        } else {
            await this.reach(target);
            await target.page().keyboard.press('Space');
        }
        await expect(target).toBeChecked();
    }

    private async steer(radio: Locator): Promise<void> {
        const keyboard = radio.page().keyboard;
        await this.tabUntil(radio, (element) => (document.activeElement as HTMLInputElement | null)?.name === (element as HTMLInputElement).name);
        await keyboard.press('Space');
        for (let presses = 0; presses < 20 && !(await radio.isChecked()); presses++) {
            await keyboard.press('ArrowDown');
        }
    }

    private async reach(target: Locator): Promise<void> {
        await this.tabUntil(target, (element) => element === document.activeElement);
    }

    private async tabUntil(target: Locator, isThere: (element: Element) => boolean): Promise<void> {
        for (let presses = 0; presses < 160; presses++) {
            if (await target.evaluate(isThere)) {
                return;
            }
            const isBehind = await target.evaluate((element) => {
                const position = document.activeElement?.compareDocumentPosition(element) ?? 0;

                return (position & Node.DOCUMENT_POSITION_PRECEDING) !== 0 && (position & Node.DOCUMENT_POSITION_CONTAINS) === 0;
            });
            await target.page().keyboard.press(isBehind ? 'Shift+Tab' : 'Tab');
            await target.page().evaluate(() => new Promise((resolve) => requestAnimationFrame(resolve)));
        }
        throw new Error(`the keyboard never reached ${target.toString()}`);
    }
}
