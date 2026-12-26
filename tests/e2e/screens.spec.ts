import { Checks } from './support/checks';
import { Matrix } from './support/matrix';
import { groups } from './support/screens';
import { Stage } from './support/stage';
import { test } from './support/test';

for (const [group, screens] of Object.entries(groups)) {
    for (const screen of screens) {
        test(`${group}/${screen.name}`, async ({ device, watcher }) => {
            const page = await device(375);
            const stage = new Stage(watcher);
            await stage.open(page, screen.scene);
            await stage.play(page, screen.steps);
            for (const look of Matrix.looks()) {
                await Matrix.wear(page, look);
                const checks = new Checks(page, `${group}/${screen.name} at ${look.width}px, ${look.theme}, motion ${look.motion}`);
                await checks.layout();
                if (look.motion === 'reduce') {
                    await checks.accessibility();
                }
            }
        });
    }
}
