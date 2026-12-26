import type { Page } from '@playwright/test';

export type Look = { width: number; theme: 'light' | 'dark'; motion: 'no-preference' | 'reduce' };

export class Matrix {
    static readonly WIDTHS = [320, 375, 768, 1024, 1440, 1920];
    static readonly THEMES = ['light', 'dark'] as const;

    static looks(): Look[] {
        const looks: Look[] = [];
        for (const theme of Matrix.THEMES) {
            for (const motion of ['no-preference', 'reduce'] as const) {
                for (const width of Matrix.WIDTHS) {
                    looks.push({ width, theme, motion });
                }
            }
        }

        return looks;
    }

    static async wear(page: Page, look: Look): Promise<void> {
        await page.emulateMedia({ colorScheme: look.theme, reducedMotion: look.motion });
        await page.setViewportSize({ width: look.width, height: 900 });
        await page.evaluate(async () => {
            document.getAnimations().forEach((animation) => animation.finish());
            await Promise.allSettled([...document.images].map((image) => image.decode()));
        });
    }
}
