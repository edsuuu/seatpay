import { Environment } from './support/environment';
import { GuestDevice } from './support/guest-device';
import { Hand } from './support/hand';
import { Salon } from './support/salon';
import { StationScreen } from './support/station';
import { expect, test } from './support/test';
import { Waiter } from './support/waiter';

test('two waiters touching the same free table get one tab and one code', async ({ signIn }) => {
    const { table } = new Environment(process.env.E2E_PORT ?? '4362').scene('freeTable');
    const waiters = [new Waiter(await signIn('garcom@seatpay.test')), new Waiter(await signIn('garcom@seatpay.test'))];
    for (const waiter of waiters) {
        await waiter.visit(table);
    }

    const [first, second] = await Promise.all(waiters.map((waiter) => waiter.open()));
    expect(first).toBe(second);
});

test('a new code, a removed device and an order without owner', async ({ signIn, device }) => {
    const salon = new Salon(await signIn('garcom@seatpay.test'), device);
    const [ana] = await salon.seat(['Ana'], 'touch');
    const waiter = salon.waiter.page;
    const address = new URL(await salon.waiter.address()).pathname;
    const oldPin = await salon.waiter.pin();
    await waiter.getByRole('button', { name: 'Gerar outro código' }).click();
    await expect(waiter.getByTestId('pin')).not.toHaveText(oldPin);

    const caio = new GuestDevice(await device(375), new Hand('touch'));
    await caio.join(address, await salon.waiter.pin(), 'Caio');
    await expect(waiter.getByTestId('person')).toHaveCount(2);
    waiter.once('dialog', (dialog) => dialog.accept());
    await waiter.getByRole('button', { name: 'Remover Caio' }).click();
    await expect(waiter.getByTestId('person')).toHaveCount(1);
    await caio.page.reload();
    await expect(caio.page.getByLabel('Código da mesa')).toBeVisible();

    await waiter.getByRole('link', { name: 'Lançar pedido' }).click();
    const dish = waiter.locator('details.dish').filter({ hasText: 'Chope' });
    await dish.locator('> summary').click();
    await waiter.waitForLoadState();
    await dish.getByLabel('500 ml').check();
    await dish.getByLabel('Quantos').fill('2');
    await dish.getByRole('button', { name: 'Pôr na comanda' }).click();
    await waiter.getByRole('button', { name: 'Enviar pedido: 2 por R$ 36,00' }).click();

    await expect(waiter.getByTestId('tab-item').filter({ hasText: 'Chope' })).toContainText('sem dono');
    await expect(ana.item('Chope')).toBeVisible({ timeout: 6_000 });
    await expect(ana.stub('Mesa')).toContainText('R$ 36,00');
});

test('the waiter delivers what is ready, cancels with a reason and closes an empty table', async ({ signIn, device }) => {
    const salon = new Salon(await signIn('garcom@seatpay.test'), device);
    const [ana] = await salon.seat(['Ana'], 'touch');
    const kitchen = new StationScreen(await signIn('cozinha@seatpay.test'));
    const waiter = salon.waiter.page;
    await ana.choose('Batata frita', [], 2);
    await ana.send();
    await kitchen.start(salon.tableName);
    await kitchen.finish(salon.tableName);

    const fries = waiter.getByTestId('tab-item').filter({ hasText: 'Batata frita' });
    await fries.getByRole('button', { name: 'Entregue: Batata frita' }).click();
    await expect(ana.item('Batata frita').getByTestId('status')).toHaveText('entregue', { timeout: 6_000 });

    for (const left of ['R$ 24,00', 'R$ 0,00']) {
        const live = fries.filter({ hasNotText: 'cancelado' });
        await live.getByText('Cancelar um').click();
        await live.getByLabel('Motivo').fill('Veio queimada');
        await live.getByRole('button', { name: 'Cancelar 1 Batata frita' }).click();
        await expect(waiter.getByTestId('due')).toHaveText(left);
    }
    waiter.once('dialog', (dialog) => dialog.accept());
    await waiter.getByRole('button', { name: 'Fechar mesa sem consumo' }).click();
    await expect(salon.waiter.table(salon.tableName)).toContainText('livre');
});
