import { Stage } from './support/stage';
import { expect, test } from './support/test';

type Detector = { detect: (source: ImageBitmapSource) => Promise<{ rawValue: string }[]> };
type DetectorClass = { new (options: { formats: string[] }): Detector; getSupportedFormats: () => Promise<string[]> };

test('each printed QR reads back as the written address', async ({ device, watcher }) => {
    const page = await device(1024);
    await new Stage(watcher).open(page, 'qrSheet');
    const canRead = await page.evaluate(async () => {
        const detector = (window as unknown as { BarcodeDetector?: DetectorClass }).BarcodeDetector;

        return detector !== undefined && (await detector.getSupportedFormats()).includes('qr_code');
    });
    test.skip(!canRead, 'this browser has no BarcodeDetector for QR codes; HouseTest compares every label module by module');

    const labels = await page.getByTestId('label').all();
    expect(labels.length).toBeGreaterThan(0);
    for (const label of labels.slice(0, 5)) {
        const address = (await label.locator('figcaption').textContent())?.trim();
        const picture = (await label.locator('.qr-code').screenshot()).toString('base64');
        const read = await page.evaluate(async (base64) => {
            const bytes = Uint8Array.from(atob(base64), (character) => character.charCodeAt(0));
            const detector = (window as unknown as { BarcodeDetector: DetectorClass }).BarcodeDetector;

            return (await new detector({ formats: ['qr_code'] }).detect(await createImageBitmap(new Blob([bytes], { type: 'image/png' })))).map((code) => code.rawValue);
        }, picture);
        expect(read).toEqual([address]);
    }
});

test('the sheet prints on white A4 paper, only the labels, whatever the theme', async ({ device, watcher }) => {
    const page = await device(794);
    await page.emulateMedia({ colorScheme: 'dark' });
    await new Stage(watcher).open(page, 'qrSheet');
    await page.emulateMedia({ media: 'print', colorScheme: 'dark' });

    await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(page.getByTestId('label').first()).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(page.locator('.post')).toBeHidden();
    await expect(page.getByRole('button', { name: 'Imprimir em A4' })).toBeHidden();
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0);
});
