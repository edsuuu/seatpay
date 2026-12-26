import { join } from 'node:path';
import { Matrix } from '../support/matrix';
import { groups } from '../support/screens';
import { Privacy } from '../support/privacy';
import { Stage } from '../support/stage';
import { test } from '../support/test';

for (const [group, screens] of Object.entries(groups)) {
    for (const screen of screens) {
        test(`${group}/${screen.name}`, async ({ device, watcher }) => {
            const page = await device(375);
            const stage = new Stage(watcher);
            await stage.open(page, screen.scene);
            await stage.play(page, screen.steps);
            await new Privacy(page).check();
            for (const theme of Matrix.THEMES) {
                for (const width of Matrix.WIDTHS) {
                    await Matrix.wear(page, { width, theme, motion: 'reduce' });
                    await page.evaluate(() => window.scrollTo(0, 0));
                    const path = join('docs/evidence/design', group, `${screen.name}-${String(width).padStart(4, '0')}-${theme}.webp`);
                    await page.screenshot({ path, fullPage: true, type: 'webp', quality: 40 });
                }
            }
        });
    }
}
