import type { Page } from '@playwright/test';
import { expect, test } from './support/test';
import { Watcher } from './support/watcher';

class GuestDevice {
    readonly page: Page;

    constructor(page: Page) {
        this.page = page;
    }

    async join(address: string, pin: string, nickname: string): Promise<void> {
        await this.page.goto(address);
        await this.page.getByLabel('Código da mesa').fill(pin);
        await this.page.getByLabel('Seu apelido').fill(nickname);
        await this.page.getByRole('button', { name: 'Entrar na comanda' }).click();
        await expect(this.page.getByText(`Você é ${nickname}`)).toBeVisible();
    }

    async choose(item: string, options: string[], quantity = 1): Promise<void> {
        const dish = this.page.getByRole('form', { name: item });
        for (const option of options) {
            await dish.getByLabel(option).check();
        }
        await dish.getByLabel('Quantos').fill(String(quantity));
        await dish.getByRole('button', { name: 'Pôr na comanda' }).click();
        await expect(this.page.getByTestId('cart-line').filter({ hasText: item })).toBeVisible();
    }

    async send(): Promise<void> {
        await this.page.getByRole('button', { name: 'Enviar pedido' }).click();
        await expect(this.page.getByTestId('cart-line')).toHaveCount(0);
    }

    async expectStatus(item: string, status: string): Promise<void> {
        await expect(this.page.getByTestId('tab-item').filter({ hasText: item }).getByTestId('status')).toHaveText(status);
    }
}

test('journey: from the QR address to the paid tab', async ({ signIn, device, camera }) => {
    const waiter = await signIn('garcom@seatpay.test');
    const kitchen = await signIn('cozinha@seatpay.test');
    const bar = await signIn('bar@seatpay.test');
    const table = waiter.getByTestId('table').filter({ hasText: 'Mesa 1' });
    const address = (await table.getByRole('link', { name: 'Endereço do QR' }).getAttribute('href')) ?? '';

    const visitor = await device(375);
    await visitor.goto(address);
    await expect(visitor.getByText('A mesa ainda não foi aberta')).toBeVisible();
    await expect(visitor.getByRole('button', { name: 'Pôr na comanda' })).toHaveCount(0);
    await camera.shoot(visitor, 'closed-table');

    await camera.shoot(waiter, 'floor-free');
    await table.getByRole('button', { name: 'Abrir mesa' }).click();
    const pin = (await table.getByTestId('pin').textContent()) ?? '';
    expect(pin).toMatch(/^\d{4}$/);

    const ana = new GuestDevice(visitor);
    const caio = new GuestDevice(await device(375));
    await ana.join(address, pin, 'Ana');
    await caio.join(address, pin, 'Caio');

    await ana.choose('Sanduíche de pernil', ['Ciabatta', 'Queijo']);
    await camera.shoot(ana.page, 'choosing');
    await ana.send();
    await caio.choose('Chope', ['500 ml'], 2);
    await caio.send();
    await expect(ana.page.getByTestId('total')).toHaveText('R$ 75,00');
    await camera.shoot(ana.page, 'ordered');

    await expect(kitchen.getByTestId('ticket')).toHaveCount(1);
    await expect(kitchen.getByTestId('ticket')).toContainText('1 Sanduíche de pernil');
    await expect(kitchen.getByTestId('ticket')).not.toContainText('Chope');
    await expect(bar.getByTestId('ticket')).toContainText('2 Chope');
    await kitchen.getByRole('button', { name: 'Começar' }).click();
    await ana.expectStatus('Sanduíche de pernil', 'preparando');
    await camera.shoot(kitchen, 'kitchen');
    await kitchen.getByRole('button', { name: 'Pronto' }).click();
    await expect(kitchen.getByText('Nenhum pedido esperando.')).toBeVisible();
    await bar.getByRole('button', { name: 'Começar' }).click();
    await bar.getByRole('button', { name: 'Pronto' }).click();
    await caio.expectStatus('Chope', 'pronto');

    await expect(waiter.getByTestId('to-deliver')).toHaveCount(2);
    await camera.shoot(waiter, 'floor-ready');
    await waiter.getByRole('button', { name: 'Entregue: Sanduíche de pernil, Mesa 1' }).click();
    await waiter.getByRole('button', { name: 'Entregue: Chope, Mesa 1' }).click();
    await caio.expectStatus('Chope', 'entregue');

    await caio.page.getByRole('button', { name: 'Pagar a mesa toda, R$ 75,00' }).click();
    await expect(caio.page.getByText('Pagamento simulado: nada é cobrado de verdade.')).toBeVisible();
    await expect(caio.page.getByRole('img', { name: 'QR code do Pix simulado' })).toBeVisible();
    await expect(ana.page.getByText('Outra pessoa da mesa está pagando.')).toBeVisible();
    await camera.shoot(caio.page, 'paying');

    const popup = caio.page.waitForEvent('popup');
    await caio.page.getByRole('link', { name: 'Abrir o Pix simulado' }).click();
    const simulator = await popup;
    await simulator.getByRole('button', { name: 'Pagar no simulador' }).click();
    await expect(simulator.getByText('Pode voltar para a comanda.')).toBeVisible();
    await camera.shoot(simulator, 'simulator');

    await expect(caio.page.getByTestId('paid-stamp')).toBeVisible();
    await expect(ana.page.getByTestId('paid-stamp')).toBeVisible();
    await camera.shoot(ana.page, 'paid');
    await expect(table.getByRole('button', { name: 'Abrir mesa' })).toBeVisible();
    await camera.shoot(waiter, 'floor-free-again');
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
