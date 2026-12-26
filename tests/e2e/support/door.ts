import { expect, type Page } from '@playwright/test';

export const SAMPLE_PASSWORD = 'boteco-de-teste';

export class Door {
    private readonly page: Page;

    constructor(page: Page) {
        this.page = page;
    }

    async enter(email: string): Promise<void> {
        await this.page.goto('/entrar');
        await this.page.getByLabel('E-mail').fill(email);
        await this.page.getByLabel('Senha').fill(SAMPLE_PASSWORD);
        await this.page.getByRole('button', { name: 'Entrar' }).click();
        await expect(this.page.getByRole('button', { name: 'Sair' })).toBeVisible();
    }
}
