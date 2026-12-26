import { expect, type Locator, type Page } from '@playwright/test';
import type { Hand } from './hand';

export class GuestDevice {
    readonly page: Page;
    readonly hand: Hand;

    constructor(page: Page, hand: Hand) {
        this.page = page;
        this.hand = hand;
    }

    async join(address: string, pin: string, nickname: string): Promise<void> {
        await this.page.goto(address);
        await this.page.evaluate(() => document.fonts.ready.then(() => null));
        await this.hand.write(this.page.getByLabel('Código da mesa'), pin);
        await this.hand.write(this.page.getByLabel('Seu apelido'), nickname);
        await this.hand.press(this.page.getByRole('button', { name: 'Entrar na comanda' }));
        await expect(this.page.getByText(`Você é ${nickname}`)).toBeVisible();
    }

    dish(item: string): Locator {
        return this.page.locator('details.dish').filter({ has: this.page.locator('.line-name', { hasText: item }) });
    }

    async openMenu(): Promise<void> {
        const menu = this.page.locator('details.menu');
        if ((await menu.getAttribute('open')) === null) {
            await this.hand.press(menu.locator('> summary'));
        }
        await expect(menu).toHaveAttribute('open');
    }

    async choose(item: string, options: string[] = [], quantity = 1, note = ''): Promise<void> {
        await this.openMenu();
        const dish = this.dish(item);
        await this.hand.press(dish.locator('> summary'));
        for (const option of options) {
            await this.hand.mark(dish.getByLabel(option));
        }
        if (quantity !== 1) {
            await this.hand.write(dish.getByLabel('Quantos'), String(quantity));
        }
        if (note !== '') {
            await this.hand.write(dish.getByLabel('Observação'), note);
        }
        await this.hand.press(dish.getByRole('button', { name: 'Pôr na comanda' }));
        await expect(this.page.getByTestId('cart-line').filter({ hasText: item })).toBeVisible();
    }

    async send(): Promise<void> {
        await this.hand.press(this.page.getByRole('button', { name: 'Enviar pedido' }));
        await expect(this.page.getByText('Pedido enviado.')).toBeVisible();
        await expect(this.page.getByTestId('cart-line')).toHaveCount(0);
    }

    item(name: string): Locator {
        return this.page.getByTestId('tab-item').filter({ hasText: name });
    }

    stub(name: string): Locator {
        return this.page.getByTestId('stub').filter({ has: this.page.getByRole('heading', { name, exact: true }) });
    }

    async claim(name: string): Promise<void> {
        await this.hand.press(this.item(name).getByRole('button'));
    }

    async pay(stub: string, button: string | RegExp): Promise<void> {
        await this.hand.press(this.stub(stub).getByRole('button', { name: button }));
        await expect(this.page.getByTestId('paying')).toBeVisible();
    }

    async answer(button: 'Pagar no simulador' | 'Recusar como o banco faria'): Promise<void> {
        const popup = this.page.waitForEvent('popup');
        await this.hand.press(this.page.getByRole('link', { name: 'Abrir o Pix simulado' }));
        const simulator = await popup;
        await this.hand.press(simulator.getByRole('button', { name: button }));
        await expect(simulator.locator('.stamp')).toBeVisible();
        await simulator.close();
        await expect(this.page.getByTestId('paying')).toHaveCount(0);
    }

    async expectBill(amounts: { total: string; paid: string; due: string }): Promise<void> {
        const soon = { timeout: 6_000 };
        await expect(this.page.getByTestId('total')).toHaveText(amounts.total, soon);
        await expect(this.page.getByTestId('paid')).toHaveText(amounts.paid, soon);
        await expect(this.page.getByTestId('due')).toHaveText(amounts.due, soon);
    }
}
