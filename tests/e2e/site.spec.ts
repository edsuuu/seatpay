import { expect, test } from './support/test';

const PAGE = 'http://127.0.0.1:4367/';

test('the tear runs once, pauses, runs again and stops when the visitor moves on', async ({ device }) => {
    const page = await device(1440);
    await page.goto(PAGE);
    const pause = page.getByRole('button', { name: 'Pausar o rasgo' });
    const replay = page.getByRole('button', { name: 'Rasgar de novo' });
    const stub = page.locator('.hero .stub').first();
    await expect(stub).toHaveCSS('rotate', '-3deg');
    await expect(pause).toBeDisabled();
    await page.waitForTimeout(500);
    expect(await page.locator('.hero').evaluate((hero) => hero.getAnimations({ subtree: true }).filter((animation) => animation.playState === 'running').length)).toBe(0);

    await replay.click();
    await pause.click();
    await expect(stub).toHaveCSS('rotate', '0deg');
    await page.waitForTimeout(2_500);
    await expect(stub).toHaveCSS('rotate', '0deg');
    await page.getByRole('button', { name: 'Continuar o rasgo' }).click();
    await expect(stub).toHaveCSS('rotate', '-3deg');
    await expect(pause).toBeDisabled();

    await replay.click();
    await page.locator('h1').click();
    await page.keyboard.press('ArrowDown');
    await expect(stub).toHaveCSS('rotate', '-3deg', { timeout: 300 });
});

test('reduced motion shows the torn foot at once, without controls', async ({ browser }) => {
    const context = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: 375, height: 812 } });
    const page = await context.newPage();
    await page.goto(PAGE);
    await expect(page.locator('.hero .stub').first()).toHaveCSS('rotate', '-3deg');
    await expect(page.getByRole('button', { name: 'Rasgar de novo' })).toBeHidden();
    expect(await page.evaluate(() => document.getAnimations().length)).toBe(0);
    await context.close();
});

test('without JavaScript everything can be read, and nothing is asked from outside', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 375, height: 812 } });
    const requests: string[] = [];
    context.on('request', (request) => requests.push(request.url()));
    const page = await context.newPage();
    await page.goto(PAGE, { waitUntil: 'networkidle' });

    for (const title of ['A mesa pede e paga pelo celular', 'Pedir pelo QR', 'Dividir a conta', 'A cozinha e o trilho dela', 'O salão', 'O caixa', 'Instalar']) {
        await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible();
    }
    await expect(page.locator('.closed .stamp')).toHaveCount(2);
    await expect(page.getByRole('button')).toHaveCount(0);
    expect(requests.filter((url) => !['null', new URL(PAGE).origin].includes(new URL(url).origin))).toEqual([]);
    await context.close();
});

test('the first fold is one tab with the torn foot, whole at 1440 by 900 and wide as the phone at 375', async ({ device }) => {
    const page = await device(1440);
    await page.goto(PAGE);
    const tab = page.locator('.hero .open-tab');
    const wide = await tab.boundingBox();
    expect(wide?.width).toBe(390);
    expect((wide?.y ?? 0) + (wide?.height ?? 0)).toBeLessThanOrEqual(900);
    await expect(tab.locator('.mark')).toHaveText(['A', 'A', 'C', 'C']);
    await expect(tab.locator('.stub')).toHaveCount(2);
    await expect(page.locator('header nav a')).toHaveCount(2);

    await page.setViewportSize({ width: 375, height: 812 });
    expect((await tab.boundingBox())?.width).toBe(375);
});
