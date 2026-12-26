import { GuestDevice } from './support/guest-device';
import { Hand } from './support/hand';
import { StationScreen } from './support/station';
import { expect, test } from './support/test';
import { Waiter } from './support/waiter';
import { Watcher } from './support/watcher';

test('journey: from the QR address to the paid tab', async ({ signIn, device, camera }) => {
    const waiter = new Waiter(await signIn('garcom@seatpay.test'));
    const kitchen = new StationScreen(await signIn('cozinha@seatpay.test'));
    const bar = new StationScreen(await signIn('bar@seatpay.test'));
    const tableName = await waiter.firstFree();
    await camera.shoot(waiter.page, 'floor-free');
    await waiter.visit(tableName);
    const address = await waiter.address();
    const [kitchenTicket, barTicket] = [kitchen.ticket(tableName), bar.ticket(tableName)];

    const visitor = await device(375);
    await visitor.goto(address);
    await expect(visitor.getByText('A mesa ainda não foi aberta')).toBeVisible();
    await expect(visitor.getByRole('button', { name: 'Pôr na comanda' })).toHaveCount(0);
    await camera.shoot(visitor, 'closed-table');

    const pin = await waiter.open();

    const ana = new GuestDevice(visitor, new Hand('touch'));
    const caio = new GuestDevice(await device(375), new Hand('touch'));
    await ana.join(address, pin, 'Ana');
    await caio.join(address, pin, 'Caio');

    await ana.choose('Sanduíche de pernil', ['Ciabatta', 'Queijo']);
    await camera.shoot(ana.page, 'choosing');
    await ana.send();
    await caio.choose('Chope', ['500 ml'], 2);
    await caio.send();
    await expect(ana.page.getByTestId('total')).toHaveText('R$ 75,00');
    await camera.shoot(ana.page, 'ordered');

    await expect(kitchenTicket).toHaveCount(1);
    await expect(kitchenTicket).toContainText('1× Sanduíche de pernil');
    await expect(kitchenTicket).not.toContainText('Chope');
    await expect(barTicket).toContainText('2× Chope');
    await kitchen.start(tableName);
    await expect(ana.item('Sanduíche de pernil').getByTestId('status')).toHaveText('preparando');
    await camera.shoot(kitchen.page, 'kitchen');
    await kitchen.finish(tableName);
    await expect(kitchenTicket).toHaveCount(0);
    await bar.start(tableName);
    await bar.finish(tableName);
    await expect(caio.item('Chope').getByTestId('status')).toHaveText('pronto');

    await waiter.page.goto('/salao');
    await expect(waiter.page.getByTestId('to-deliver').filter({ hasText: `${tableName},` })).toHaveCount(2);
    await camera.shoot(waiter.page, 'floor-ready');
    await waiter.page.getByRole('button', { name: `Entregue: Sanduíche de pernil, ${tableName}`, exact: true }).click();
    await waiter.page.getByRole('button', { name: `Entregue: Chope, ${tableName}`, exact: true }).click();
    await expect(caio.item('Chope').getByTestId('status')).toHaveText('entregue');

    await caio.hand.mark(caio.stub('Caio').getByLabel('Levar o resto da mesa'));
    await caio.pay('Caio', 'Pagar R$ 75,00');
    await expect(caio.page.getByText('Pagamento simulado: nada é cobrado de verdade.')).toBeVisible();
    await expect(caio.page.getByRole('img', { name: 'QR code do Pix simulado' })).toBeVisible();
    await expect(ana.item('Chope')).toContainText('Caio está pagando');
    await camera.shoot(caio.page, 'paying');

    const popup = caio.page.waitForEvent('popup');
    await caio.page.getByRole('link', { name: 'Abrir o Pix simulado' }).click();
    const simulator = await popup;
    await simulator.waitForLoadState();
    await simulator.getByRole('button', { name: 'Pagar no simulador' }).click();
    await expect(simulator.getByText('Pode voltar para a comanda.')).toBeVisible();
    await camera.shoot(simulator, 'simulator');

    await expect(caio.page.getByTestId('paid-stamp')).toBeVisible();
    await expect(ana.page.getByTestId('paid-stamp')).toBeVisible();
    await camera.shoot(ana.page, 'paid');
    await expect(waiter.table(tableName)).toContainText('livre');
    await camera.shoot(waiter.page, 'floor-free-again');
});

test('the watcher catches a script without nonce', async ({ browser }) => {
    const watcher = new Watcher();
    const context = await browser.newContext();
    await watcher.watch(context);
    const page = await context.newPage();
    await page.goto('/entrar');
    expect(watcher.violations()).toEqual([]);

    await page.evaluate(() => {
        const script = document.createElement('script');
        script.textContent = 'document.title = "invaded"';
        document.head.append(script);
    });

    await expect.poll(() => watcher.violations().length).toBeGreaterThan(0);
    expect(await page.title()).not.toBe('invaded');
    await context.close();
});
