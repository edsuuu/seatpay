import { Environment } from './support/environment';
import { Forger } from './support/forger';
import { GuestDevice } from './support/guest-device';
import { Hand } from './support/hand';
import { Salon } from './support/salon';
import { StationScreen } from './support/station';
import { expect, test } from './support/test';

const MARKUP = '<img src="x" onerror="document.title=\'invaded\'">';

test('a device of one table neither sees nor touches another, not even with a swapped identifier', async ({ signIn, device }) => {
    const waiter = await signIn('garcom@seatpay.test');
    const [ana, caio] = await new Salon(waiter, device).seat(['Ana', 'Caio'], 'touch');
    await ana.choose('Caipirinha');
    await ana.send();
    const claim = await caio.item('Caipirinha').getByRole('button').getAttribute('wire:click');
    const [unitId, ownerId] = (claim?.match(/\d+/g) ?? []).map(Number);
    expect(unitId).toBeGreaterThan(0);
    const [zeca] = await new Salon(waiter, device).seat(['Zeca'], 'touch');
    await zeca.choose('Batata frita');
    await zeca.send();

    const cookies = (await zeca.page.context().cookies()).filter((cookie) => cookie.name === 'seatpay_guest');
    const visitor = await device(375);
    await visitor.context().addCookies(cookies);
    await visitor.goto(ana.page.url());
    await expect(visitor.getByLabel('Código da mesa')).toBeVisible();
    await expect(visitor.getByTestId('tab-item')).toHaveCount(0);
    expect((await visitor.request.get(`${new URL(ana.page.url()).pathname}/recibo`)).url()).not.toContain('/recibo');

    const forger = new Forger(zeca.page);
    const otherToken = new URL(ana.page.url()).pathname.split('/')[2];
    const swapped = await forger.call('guest.stubs', 'payRest', [2200], { qrToken: otherToken });
    expect(swapped.ok()).toBe(false);
    expect((await forger.call('guest.tab', 'claim', [unitId, ownerId])).status()).toBe(200);

    await ana.expectBill({ total: 'R$ 22,00', paid: 'R$ 0,00', due: 'R$ 22,00' });
    await expect(ana.page.getByTestId('in-progress')).toHaveText('R$ 0,00');
    await expect(ana.stub('Ana').getByTestId('stub-amount')).toHaveText('R$ 22,00');
    await expect(ana.item('Caipirinha').locator('.mark')).toContainText('A');
});

test('the bar cannot move a line nor sell out a dish of the kitchen through the Livewire body', async ({ signIn, device }) => {
    const salon = new Salon(await signIn('garcom@seatpay.test'), device);
    const [ana] = await salon.seat(['Ana'], 'touch');
    await ana.choose('Batata frita');
    await ana.send();

    const kitchen = new StationScreen(await signIn('cozinha@seatpay.test'));
    const ticket = kitchen.ticket(salon.tableName);
    await kitchen.lower(salon.tableName);
    const orderId = Number((await ticket.getByRole('button', { name: 'Começar' }).getAttribute('wire:click'))?.replace(/\D/g, ''));
    expect(orderId).toBeGreaterThan(0);
    await kitchen.page.getByRole('link', { name: /^Esgotados/ }).click();
    const soldOut = await kitchen.page.getByRole('button', { name: 'Esgotou: Batata frita' }).getAttribute('wire:click');
    const dishId = Number(soldOut?.replace(/\D/g, ''));

    const bar = await signIn('bar@seatpay.test');
    const forger = new Forger(bar);
    expect((await forger.call('station.board', 'start', [orderId])).status()).toBe(200);
    expect((await forger.call('station.board', 'ready', [orderId])).status()).toBe(200);
    expect((await forger.call('station.board', 'start', [orderId], { stationId: 1 })).ok()).toBe(false);
    await bar.goto('/cozinha/esgotados?estacao=kitchen');
    await expect(bar.getByText('Batata frita')).toHaveCount(0);
    await forger.call('station.sold-out', 'markSoldOut', [dishId]);

    await ana.page.reload();
    await expect(ana.item('Batata frita').getByTestId('status')).toHaveText('recebido');
    await ana.openMenu();
    await expect(ana.dish('Batata frita')).toBeVisible();
    await expect(ana.page.locator('.dish.is-sold-out').filter({ hasText: 'Batata frita' })).toHaveCount(0);
});

test('a staff address turns away the wrong role, the guest and the stranger', async ({ signIn, device }) => {
    const doors: Record<string, string[]> = {
        'garcom@seatpay.test': ['/cozinha', '/cozinha/esgotados', '/caixa', '/caixa/fechamento', '/gerencia', '/gerencia/casa', '/gerencia/casa/qr', '/gerencia/relatorios'],
        'cozinha@seatpay.test': ['/salao', '/caixa', '/gerencia'],
        'caixa@seatpay.test': ['/cozinha', '/salao', '/gerencia'],
    };
    for (const [email, addresses] of Object.entries(doors)) {
        const page = await signIn(email);
        for (const address of addresses) {
            expect((await page.request.get(address)).status(), `${email} at ${address}`).toBe(403);
        }
    }

    const [ana] = await new Salon(await signIn('garcom@seatpay.test'), device).seat(['Ana'], 'touch');
    for (const visitor of [ana.page, await device(375)]) {
        for (const address of ['/salao', '/cozinha', '/caixa', '/gerencia']) {
            await visitor.goto(address);
            await expect(visitor).toHaveURL(/\/entrar$/);
        }
    }
});

test('markup in the nickname and in the note is only text on every screen', async ({ signIn, device }) => {
    const { path, table } = new Environment(process.env.E2E_PORT ?? '4362').scene('freeTable');
    const salon = new Salon(await signIn('garcom@seatpay.test'), device);
    await salon.waiter.visit(table);
    const pin = await salon.waiter.open();
    const nickname = '<b onclick=x>Ana</b>';
    const ana = new GuestDevice(await device(375), new Hand('touch'));
    await ana.join(path, pin, nickname);
    await ana.choose('Batata frita', [], 1, MARKUP);
    await ana.send();
    await expect(ana.item('Batata frita')).toContainText(MARKUP);

    const kitchen = await signIn('cozinha@seatpay.test');
    const cashier = await signIn('caixa@seatpay.test');
    await cashier.getByTestId('session').getByRole('link', { name: table, exact: true }).click();
    await salon.waiter.page.reload();
    const ticket = new StationScreen(kitchen).ticket(table);
    await expect(ticket).toContainText(MARKUP);
    await expect(ticket).toContainText(nickname);
    await expect(salon.waiter.page.getByTestId('tab-item').first()).toContainText(MARKUP);
    await expect(cashier.getByText(nickname).filter({ visible: true }).first()).toBeVisible();

    for (const page of [ana.page, kitchen, salon.waiter.page, cashier]) {
        await expect(page.locator('img[src="x"], b[onclick]')).toHaveCount(0);
        expect(await page.title()).not.toBe('invaded');
    }
});
