import { join } from 'node:path';
import auth from '../screens/auth.json' with { type: 'json' };
import guest from '../screens/guest.json' with { type: 'json' };
import simulator from '../screens/simulator.json' with { type: 'json' };
import { Matrix } from '../support/matrix';
import { type Screen, Stage } from '../support/stage';
import { test } from '../support/test';

const groups: Record<string, Screen[]> = { guest, auth, simulator };

for (const [group, screens] of Object.entries(groups)) {
    for (const screen of screens) {
        test(`${group}/${screen.name}`, async ({ device, watcher }) => {
            const page = await device(375);
            const stage = new Stage(watcher);
            await stage.open(page, screen.scene);
            await stage.play(page, screen.steps);
            for (const theme of Matrix.THEMES) {
                for (const width of Matrix.WIDTHS) {
                    await Matrix.wear(page, { width, theme, motion: 'reduce' });
                    await page.evaluate(() => window.scrollTo(0, 0));
                    const path = join('docs/evidence/design', group, `${screen.name}-${String(width).padStart(4, '0')}-${theme}.jpg`);
                    await page.screenshot({ path, fullPage: true, type: 'jpeg', quality: 70 });
                }
            }
        });
    }
}
