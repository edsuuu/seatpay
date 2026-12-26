import type { Way } from './support/hand';
import { Salon } from './support/salon';
import { expect, test } from './support/test';

for (const way of ['touch', 'keyboard'] as Way[]) {
    test(`one pays the own stub while the other touches the same items, by ${way}`, async ({ signIn, device }) => {
        const [ana, caio] = await new Salon(await signIn('garcom@seatpay.test'), device).seat(['Ana', 'Caio'], way);
        await ana.choose('Caipirinha');
        await ana.choose('Batata frita');
        await ana.send();
        await caio.choose('Suco de laranja');
        await caio.send();
        await ana.expectBill({ total: 'R$ 56,00', paid: 'R$ 0,00', due: 'R$ 56,00' });

        await caio.claim('Batata frita');
        await expect(caio.stub('Caio').getByTestId('stub-amount')).toHaveText('R$ 34,00', { timeout: 6_000 });
        await expect(ana.item('Batata frita').locator('.mark')).toContainText('C', { timeout: 6_000 });
        await expect(ana.stub('Ana').getByTestId('stub-amount')).toHaveText('R$ 22,00', { timeout: 6_000 });
        await expect(caio.item('Caipirinha').getByRole('button')).toBeVisible();

        await ana.pay('Ana', 'Pagar R$ 22,00');
        await caio.item('Caipirinha').getByRole('button').click({ timeout: 1_500 }).catch(() => null);
        await expect(caio.item('Caipirinha')).toContainText('Ana está pagando', { timeout: 6_000 });
        await expect(caio.item('Caipirinha').getByRole('button')).toHaveCount(0);
        await expect(caio.stub('Ana')).toHaveAttribute('data-state', 'paying');

        await ana.answer('Pagar no simulador');
        await caio.expectBill({ total: 'R$ 56,00', paid: 'R$ 22,00', due: 'R$ 34,00' });
        await expect(caio.stub('Ana')).toHaveAttribute('data-state', 'paid');
        await expect(caio.item('Caipirinha')).toContainText('pago por Ana');

        await caio.pay('Caio', 'Pagar R$ 34,00');
        await caio.answer('Pagar no simulador');
        for (const guest of [ana, caio]) {
            await expect(guest.page.getByTestId('paid-stamp')).toBeVisible({ timeout: 6_000 });
            await guest.expectBill({ total: 'R$ 56,00', paid: 'R$ 56,00', due: 'R$ 0,00' });
            await expect(guest.page.locator('[data-testid="stub"][data-state="paid"]')).toHaveCount(2);
        }
    });

    test(`split in three, two devices take a part and the rest goes in one payment, by ${way}`, async ({ signIn, device }) => {
        const [ana, caio] = await new Salon(await signIn('garcom@seatpay.test'), device).seat(['Ana', 'Caio'], way);
        await ana.choose('Bolinho de feijoada', [], 2);
        await ana.choose('Caipirinha', [], 2);
        await ana.send();

        await ana.hand.press(ana.page.locator('details.divide > summary'));
        await ana.hand.write(ana.page.getByLabel('Em quantas partes'), '3');
        await ana.hand.press(ana.page.getByRole('button', { name: 'Rasgar a conta' }));
        await expect(ana.stub('Parte 1').getByTestId('stub-amount')).toHaveText('R$ 33,34');
        await ana.hand.press(ana.page.getByRole('button', { name: 'Desfazer a divisão' }));
        await expect(ana.stub('Parte 1')).toHaveCount(0);

        await ana.hand.press(ana.page.locator('details.divide > summary'));
        await ana.hand.press(ana.page.getByRole('button', { name: 'Rasgar a conta' }));
        await expect(caio.stub('Parte 3').getByTestId('stub-amount')).toHaveText('R$ 33,33', { timeout: 6_000 });

        await ana.pay('Parte 1', 'Pagar esta parte');
        await expect(caio.stub('Parte 1')).toHaveAttribute('data-state', 'paying', { timeout: 6_000 });
        await expect(caio.page.getByRole('button', { name: 'Desfazer a divisão' })).toHaveCount(0);
        await caio.pay('Parte 2', 'Pagar esta parte');
        await ana.answer('Pagar no simulador');
        await caio.answer('Pagar no simulador');
        await ana.expectBill({ total: 'R$ 100,00', paid: 'R$ 66,67', due: 'R$ 33,33' });

        await ana.pay('Ana', /Pagar o resto da mesa/);
        await ana.answer('Pagar no simulador');
        await expect(ana.page.getByTestId('paid-stamp')).toBeVisible({ timeout: 6_000 });
        await caio.expectBill({ total: 'R$ 100,00', paid: 'R$ 100,00', due: 'R$ 0,00' });
        await expect(caio.page.locator('[data-testid="stub"][data-state="paid"]')).toHaveCount(3);
    });

    test(`a new order while the whole table is being paid stays to be paid, by ${way}`, async ({ signIn, device }) => {
        const [ana, caio] = await new Salon(await signIn('garcom@seatpay.test'), device).seat(['Ana', 'Caio'], way);
        await ana.choose('Caipirinha');
        await ana.send();
        await caio.choose('Suco de laranja');
        await caio.send();
        await ana.expectBill({ total: 'R$ 32,00', paid: 'R$ 0,00', due: 'R$ 32,00' });

        await ana.hand.mark(ana.stub('Ana').getByLabel('Levar o resto da mesa'));
        await ana.pay('Ana', 'Pagar R$ 32,00');
        await caio.choose('Batata frita');
        await caio.send();
        await ana.answer('Pagar no simulador');

        await expect(ana.page.getByTestId('paid-stamp')).toHaveCount(0);
        await ana.expectBill({ total: 'R$ 56,00', paid: 'R$ 32,00', due: 'R$ 24,00' });
        await expect(ana.stub('Caio').filter({ hasText: 'a pagar' }).getByTestId('stub-amount')).toHaveText('R$ 24,00');
        await caio.pay('Caio', 'Pagar R$ 24,00');
        await caio.answer('Pagar no simulador');
        await expect(caio.page.getByTestId('paid-stamp')).toBeVisible({ timeout: 6_000 });
    });

    test(`a refused and a canceled Pix release the bill, and the next one pays, by ${way}`, async ({ signIn, device }) => {
        const [ana, caio] = await new Salon(await signIn('garcom@seatpay.test'), device).seat(['Ana', 'Caio'], way);
        await ana.choose('Caipirinha');
        await ana.send();

        await ana.pay('Ana', 'Pagar R$ 22,00');
        await expect(ana.page.getByText('Pagamento simulado: nada é cobrado de verdade.')).toBeVisible();
        await expect(ana.page.getByTestId('time-left')).toHaveText(/^\d:\d\d$/);
        await ana.answer('Recusar como o banco faria');
        await expect(ana.page.getByTestId('outcome')).toHaveText('recusado');
        await caio.expectBill({ total: 'R$ 22,00', paid: 'R$ 0,00', due: 'R$ 22,00' });

        await ana.pay('Ana', 'Pagar R$ 22,00');
        await ana.hand.press(ana.page.getByRole('button', { name: 'Cancelar este Pix' }));
        await expect(ana.page.getByTestId('outcome')).toHaveText('cancelado');

        await ana.pay('Ana', 'Pagar R$ 22,00');
        await ana.answer('Pagar no simulador');
        await expect(ana.page.getByTestId('paid-stamp')).toBeVisible({ timeout: 6_000 });
        await expect(caio.page.getByTestId('paid-stamp')).toBeVisible({ timeout: 6_000 });
    });
}

test('paying an amount that changed asks to check the bill', async ({ signIn, device }) => {
    const [ana, caio] = await new Salon(await signIn('garcom@seatpay.test'), device).seat(['Ana', 'Caio'], 'touch');
    await ana.choose('Caipirinha');
    await ana.send();
    await expect(caio.item('Caipirinha').getByRole('button')).toBeVisible({ timeout: 6_000 });
    await expect(ana.stub('Ana').getByTestId('stub-amount')).toHaveText('R$ 22,00');

    await ana.page.evaluate(() => {
        const { Livewire } = window as unknown as { Livewire: { getByName: (name: string) => { payMine: (cents: number) => void }[] } };
        Livewire.getByName('guest.stubs')[0].payMine(100);
    });

    await expect(ana.page.getByText('A conta mudou.')).toBeVisible();
    await expect(ana.page.getByTestId('due')).toHaveText('R$ 22,00');
});

test('reduced motion shows the torn and stamped foot without animation', async ({ device, signIn }) => {
    const [ana] = await new Salon(await signIn('garcom@seatpay.test'), device).seat(['Ana'], 'touch');
    await ana.page.emulateMedia({ reducedMotion: 'reduce' });
    await ana.choose('Caipirinha');
    await ana.send();
    await ana.pay('Ana', 'Pagar R$ 22,00');
    await ana.answer('Pagar no simulador');

    const stub = ana.page.locator('.is-torn .stub');
    await expect(stub).toHaveCSS('rotate', '-3deg');
    await expect(stub).toHaveCSS('transition-duration', '0s');
    await expect(ana.page.getByTestId('paid-stamp')).toHaveCSS('animation-name', 'none');
    expect(await ana.page.evaluate(() => document.getAnimations().length)).toBe(0);
});
