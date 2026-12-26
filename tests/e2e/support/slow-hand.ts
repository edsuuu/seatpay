import type { Locator } from '@playwright/test';
import { Hand } from './hand';

export class SlowHand extends Hand {
    private readonly pause: number;

    constructor(pause = 500) {
        super('touch');
        this.pause = pause;
    }

    override async press(target: Locator): Promise<void> {
        await this.approach(target);
        await super.press(target);
        await target.page().waitForTimeout(this.pause);
    }

    override async write(target: Locator, text: string): Promise<void> {
        await this.approach(target);
        await target.fill('');
        await target.pressSequentially(text, { delay: 90 });
        await target.page().waitForTimeout(this.pause / 2);
    }

    override async mark(target: Locator): Promise<void> {
        await this.approach(target);
        await super.mark(target);
        await target.page().waitForTimeout(this.pause / 2);
    }

    private async approach(target: Locator): Promise<void> {
        await target.waitFor({ state: 'visible' });
        await target.evaluate((element) => element.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        await target.page().waitForTimeout(650);
        await target.evaluate((element) => {
            const box = element.getBoundingClientRect();
            const ring = document.createElement('div');
            ring.setAttribute('aria-hidden', 'true');
            Object.assign(ring.style, {
                position: 'fixed', zIndex: '9', left: `${box.left + box.width / 2 - 24}px`, top: `${box.top + box.height / 2 - 24}px`,
                width: '48px', height: '48px', border: '4px solid', borderRadius: '50%', pointerEvents: 'none', color: 'var(--ink)', background: 'rgb(255 255 255 / .35)',
            });
            document.body.append(ring);
            setTimeout(() => ring.remove(), 700);
        });
        await target.page().waitForTimeout(250);
    }
}
