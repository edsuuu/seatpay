import { userInfo } from 'node:os';
import { expect, type Page } from '@playwright/test';

export class Privacy {
    private readonly page: Page;

    constructor(page: Page) {
        this.page = page;
    }

    async check(): Promise<void> {
        const text = await this.page.evaluate(() => [document.body.innerText, ...[...document.querySelectorAll('input')].map((input) => input.value)].join('\n'));
        const emails = (text.match(/[\w.+-]+@[\w-]+\.[\w.-]+/g) ?? []).filter((email) => !email.endsWith('@seatpay.test'));

        expect(emails, 'only sample e-mails').toEqual([]);
        expect(text).not.toMatch(/\/(Users|home)\//);
        expect(text).not.toContain(`/${userInfo().username}/`);
    }
}
