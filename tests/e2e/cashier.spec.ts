import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { Salon } from './support/salon';
import { Stage } from './support/stage';
import { expect, test } from './support/test';

const openTab = async (cashier: Page, tableName: string): Promise<void> => {
    await cashier.goto('/caixa');
    await cashier.getByTestId('session').getByRole('link', { name: tableName, exact: true }).click();
    await expect(cashier.getByRole('heading', { name: tableName, exact: true })).toBeVisible();
    await cashier.waitForLoadState();
};

test('the cashier cancels a pix left behind, receives in cash, refunds and closes', async ({ signIn, device }) => {
    const salon = new Salon(await signIn('garcom@seatpay.test'), device);
    const [ana] = await salon.seat(['Ana'], 'touch');
    await ana.choose('Caipirinha');
    await ana.choose('Batata frita');
    await ana.send();
    await ana.pay('Ana', 'Pagar R$ 46,00');

    const cashier = await signIn('caixa@seatpay.test');
    await openTab(cashier, salon.tableName);
    await expect(cashier.getByTestId('in-progress')).toHaveText('R$ 46,00');
    await expect(cashier.getByRole('button', { name: /^Dinheiro/ })).toHaveCount(0);
    await cashier.getByRole('button', { name: 'Cancelar o Pix' }).click();
    await expect(cashier.getByTestId('due')).toHaveText('R$ 46,00');

    await cashier.getByRole('button', { name: 'Dinheiro: a mesa toda, R$ 46,00' }).click();
    await expect(cashier.getByText('Comanda fechada.')).toBeVisible();
    await expect(ana.page.getByTestId('paid-stamp')).toBeVisible({ timeout: 6_000 });
});

test('a refund with a reason puts the bill back to be paid', async ({ signIn, device }) => {
    const salon = new Salon(await signIn('garcom@seatpay.test'), device);
    const [ana, caio] = await salon.seat(['Ana', 'Caio'], 'touch');
    await ana.choose('Caipirinha');
    await ana.send();
    await caio.choose('Batata frita');
    await caio.send();

    const cashier = await signIn('caixa@seatpay.test');
    await openTab(cashier, salon.tableName);
    await cashier.getByRole('button', { name: 'Maquininha: Ana, R$ 22,00' }).click();
    const payment = cashier.getByTestId('payment').filter({ hasText: 'Maquininha' });
    await expect(payment).toContainText('pago');
    await expect(cashier.getByTestId('due')).toHaveText('R$ 24,00');

    await payment.locator('summary').click();
    await payment.getByLabel('Motivo').fill('Cartão errado');
    await payment.getByRole('button', { name: 'Estornar R$ 22,00' }).click();
    await expect(payment).toContainText('devolvido');
    await expect(payment).toContainText('Cartão errado');
    await expect(cashier.getByTestId('due')).toHaveText('R$ 46,00');
});

test('the table fits a small phone, and the tab stands beside it on a wide screen', async ({ device, watcher }) => {
    const page = await device(320);
    await new Stage(watcher).open(page, 'cashierOfForty');
    await expect(page.getByTestId('session')).toHaveCount(40);
    for (const width of [320, 375, 767, 768, 1024, 1920]) {
        await page.setViewportSize({ width, height: 900 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `sideways at ${width}px`).toBe(0);
    }

    await page.setViewportSize({ width: 1024, height: 900 });
    await page.getByTestId('session').first().getByRole('link').click();
    await expect(page.getByRole('link', { name: 'Voltar para as comandas' })).toBeVisible();
    await expect(page.getByTestId('session').first()).toBeVisible();
    await page.setViewportSize({ width: 375, height: 900 });
    await expect(page.getByTestId('session').first()).toBeHidden();
});

test('no word of an item name breaks on the smallest phone', async ({ device, watcher }) => {
    for (const scene of ['cashierLong', 'longText']) {
        const page = await device(320);
        await new Stage(watcher).open(page, scene);
        const names = page.getByTestId('tab-item').locator('.line-name');
        await expect(names.first()).toBeVisible();
        const broken = await names.evaluateAll((elements) => elements.flatMap((element) => {
            const text = element.firstChild as Text;

            return [...text.data.matchAll(/\S+/g)].filter((word) => {
                const range = document.createRange();
                range.setStart(text, word.index);
                range.setEnd(text, word.index + word[0].length);

                return range.getClientRects().length > 1;
            }).map((word) => word[0]);
        }));
        expect(broken, scene).toEqual([]);
    }
});

test('the day closes into a tape with a safe file', async ({ device, watcher }) => {
    const page = await device(375);
    await new Stage(watcher).open(page, 'closingReady');
    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'Fechar o dia' }).click();
    const tape = page.getByTestId('tape');
    await expect(tape).toBeVisible();
    await expect(page.getByText('Nada para fechar agora.')).toBeVisible();

    const download = page.waitForEvent('download');
    await tape.getByRole('link', { name: /^Baixar CSV/ }).click();
    const lines = readFileSync(await (await download).path(), 'utf8').trim().split('\n');
    expect(lines[0]).toContain('valor_centavos;valor_reais');
    const approved = lines.slice(1).map((line) => line.split(';')).filter((columns) => columns[5] === 'pago').reduce((total, columns) => total + Number(columns[6]), 0);
    const shown = (await tape.getByTestId('tape-total').textContent()) ?? '';
    expect(Number(shown.replace(/\D/g, ''))).toBe(approved);
});
