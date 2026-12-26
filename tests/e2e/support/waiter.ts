import { expect, type Locator, type Page } from '@playwright/test';

export class Waiter {
    readonly page: Page;

    constructor(page: Page) {
        this.page = page;
    }

    table(name: string): Locator {
        return this.page.getByTestId('table').filter({ has: this.page.getByRole('heading', { name, exact: true }) });
    }

    async firstFree(): Promise<string> {
        await this.page.goto('/salao');

        return (await this.page.getByTestId('table').filter({ hasText: 'livre' }).first().getByRole('heading').textContent()) ?? '';
    }

    async visit(name: string): Promise<void> {
        await this.page.goto('/salao');
        await this.table(name).getByRole('link').click();
        await expect(this.page.getByRole('link', { name: 'Voltar para as mesas' })).toBeVisible();
        await this.page.waitForLoadState();
    }

    async address(): Promise<string> {
        return (await this.page.getByTestId('table-address').getAttribute('href')) ?? '';
    }

    async open(): Promise<string> {
        await this.page.getByRole('button', { name: 'Abrir mesa' }).click();

        return this.pin();
    }

    async pin(): Promise<string> {
        await expect(this.page.getByTestId('pin')).toHaveText(/^\d{4}$/);

        return (await this.page.getByTestId('pin').textContent()) ?? '';
    }
}
