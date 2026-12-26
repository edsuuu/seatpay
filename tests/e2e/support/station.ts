import type { Locator, Page } from '@playwright/test';

export class StationScreen {
    readonly page: Page;

    constructor(page: Page) {
        this.page = page;
    }

    ticket(tableName: string): Locator {
        return this.page.getByTestId('ticket').filter({ has: this.page.getByRole('heading', { name: tableName, exact: true }) });
    }

    async lower(tableName: string): Promise<void> {
        await this.ticket(tableName).getByRole('button', { name: tableName, exact: true }).click();
    }

    async start(tableName: string): Promise<void> {
        await this.lower(tableName);
        await this.ticket(tableName).getByRole('button', { name: 'Começar' }).click();
    }

    async finish(tableName: string): Promise<void> {
        await this.ticket(tableName).getByRole('button', { name: 'Pronto' }).click();
    }
}
