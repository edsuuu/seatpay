import { Salon } from './support/salon';
import { StationScreen } from './support/station';
import { expect, test } from './support/test';

test('night: from the open table to the tape of the day', async ({ signIn, device }) => {
    const salon = new Salon(await signIn('garcom@seatpay.test'), device);
    const [ana, caio, bia] = await salon.seat(['Ana', 'Caio', 'Bia'], 'touch', 'quietHouse');
    const kitchen = new StationScreen(await signIn('cozinha@seatpay.test'));
    const bar = new StationScreen(await signIn('bar@seatpay.test'));

    await ana.choose('Sanduíche de pernil', ['Ciabatta'], 1, 'Sem cebola');
    await caio.choose('Bolinho de feijoada');
    await caio.choose('Caipirinha');
    await Promise.all([ana.send(), caio.send()]);
    await ana.expectBill({ total: 'R$ 85,00', paid: 'R$ 0,00', due: 'R$ 85,00' });

    await expect(kitchen.ticket(salon.tableName)).toHaveCount(2);
    await expect(kitchen.ticket(salon.tableName).filter({ hasText: 'Ana' })).toContainText('Sem cebola');
    for (const nickname of ['Ana', 'Caio']) {
        const ticket = kitchen.ticket(salon.tableName).filter({ hasText: nickname });
        await ticket.getByRole('button', { name: salon.tableName, exact: true }).click();
        await ticket.getByRole('button', { name: 'Começar' }).click();
        await ticket.getByRole('button', { name: 'Pronto' }).click();
        await expect(ticket).toHaveCount(0);
    }
    await bar.start(salon.tableName);
    await bar.finish(salon.tableName);

    const waiter = salon.waiter.page;
    for (const dish of ['Sanduíche de pernil', 'Bolinho de feijoada', 'Caipirinha']) {
        await waiter.getByRole('button', { name: `Entregue: ${dish}` }).click();
    }
    await expect(caio.item('Caipirinha').getByTestId('status')).toHaveText('entregue', { timeout: 6_000 });

    await ana.pay('Ana', 'Pagar R$ 35,00');
    await ana.answer('Pagar no simulador');
    await caio.expectBill({ total: 'R$ 85,00', paid: 'R$ 35,00', due: 'R$ 50,00' });

    await caio.hand.press(caio.page.locator('details.divide > summary'));
    await caio.hand.write(caio.page.getByLabel('Em quantas partes'), '2');
    await caio.hand.press(caio.page.getByRole('button', { name: 'Rasgar a conta' }));
    await expect(bia.stub('Parte 2').getByTestId('stub-amount')).toHaveText('R$ 25,00', { timeout: 6_000 });
    await caio.pay('Parte 1', 'Pagar esta parte');
    await bia.pay('Parte 2', 'Pagar esta parte');
    await caio.answer('Pagar no simulador');
    await bia.answer('Pagar no simulador');
    for (const guest of [ana, caio, bia]) {
        await expect(guest.page.getByTestId('paid-stamp')).toBeVisible({ timeout: 6_000 });
        await guest.expectBill({ total: 'R$ 85,00', paid: 'R$ 85,00', due: 'R$ 0,00' });
    }
    await waiter.goto('/salao');
    await expect(salon.waiter.table(salon.tableName)).toContainText('livre');

    const cashier = await signIn('caixa@seatpay.test');
    await cashier.goto('/caixa/fechamento');
    await expect(cashier.getByText('1 comanda fechada espera este fechamento.')).toBeVisible();
    cashier.once('dialog', (dialog) => dialog.accept());
    await cashier.getByRole('button', { name: 'Fechar o dia' }).click();
    await expect(cashier.getByText('Nada para fechar agora.')).toBeVisible();
    await expect(cashier.getByTestId('tape').getByTestId('tape-total')).toHaveText('R$ 85,00');
});
