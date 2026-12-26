import { Environment } from './support/environment';
import type { Way } from './support/hand';
import { Salon } from './support/salon';
import { Stage } from './support/stage';
import { StationScreen } from './support/station';
import { expect, test } from './support/test';

for (const way of ['touch', 'keyboard'] as Way[]) {
    test(`guest orders with options and follows the item, by ${way}`, async ({ signIn, device }) => {
        const waiter = await signIn('garcom@seatpay.test');
        const kitchen = new StationScreen(await signIn('cozinha@seatpay.test'));
        const salon = new Salon(waiter, device);
        const [ana] = await salon.seat(['Ana'], way);
        await expect(ana.page.locator('details.menu')).toHaveAttribute('open');

        await ana.choose('Sanduíche de pernil', ['Ciabatta', 'Queijo'], 2, 'Bem passado');
        await expect(ana.dish('Sanduíche de pernil')).not.toHaveAttribute('open');
        await expect(ana.page.getByRole('button', { name: 'Enviar pedido: 2 por R$ 78,00' })).toBeVisible();

        await ana.page.reload();
        const line = ana.page.getByTestId('cart-line');
        await expect(line).toContainText('Ciabatta, Queijo');
        await expect(line).toContainText('Bem passado');
        await ana.hand.press(line.getByRole('button', { name: 'Um a menos: Sanduíche de pernil' }));
        await expect(ana.page.getByRole('button', { name: 'Enviar pedido: 1 por R$ 39,00' })).toBeVisible();

        await ana.send();
        await expect(ana.page.locator('details.menu')).not.toHaveAttribute('open');
        await expect(ana.item('Sanduíche de pernil').getByTestId('status')).toHaveText('recebido');
        await expect(ana.stub('Ana').getByTestId('stub-amount')).toHaveText('R$ 39,00');

        await kitchen.start(salon.tableName);
        await expect(ana.item('Sanduíche de pernil').getByTestId('status')).toHaveText('preparando', { timeout: 6_000 });
        await kitchen.finish(salon.tableName);
        await expect(ana.item('Sanduíche de pernil').getByTestId('status')).toHaveText('pronto', { timeout: 6_000 });
    });
}

test('without JavaScript the menu can still be read', async ({ browser }) => {
    const address = new Environment(process.env.E2E_PORT ?? '4362').scene('freeTable').path;
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 375, height: 900 } });
    const page = await context.newPage();
    await page.goto(address);

    await expect(page.getByText('Sanduíche de pernil')).toBeVisible();
    await expect(page.getByText('R$ 28,00')).toBeVisible();
    await expect(page.locator('noscript .notice')).toBeVisible();
    await context.close();
});

test('on a wide screen the menu stays open and does not promise to close', async ({ device, watcher }) => {
    const page = await device(1024);
    await new Stage(watcher).open(page, 'freshTab');

    await expect(page.locator('details.menu')).toHaveAttribute('open');
    expect(await page.locator('.menu > summary').evaluate((summary) => getComputedStyle(summary, '::after').content)).toBe('none');
});

test('the theme follows the system and reduced motion shows the final state', async ({ device }) => {
    const page = await device(375);
    await page.emulateMedia({ colorScheme: 'dark', reducedMotion: 'reduce' });
    await page.goto('/entrar');

    const sheet = page.locator('.sheet').first();
    await expect(sheet).toHaveCSS('background-color', 'rgb(28, 21, 18)');
    await page.emulateMedia({ colorScheme: 'light' });
    await expect(sheet).toHaveCSS('background-color', 'rgb(255, 246, 214)');
});
