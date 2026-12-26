import { expect, type Page } from '@playwright/test';
import { Environment } from './environment';
import { GuestDevice } from './guest-device';
import { Hand, type Way } from './hand';

export class Salon {
    private readonly waiter: Page;
    private readonly device: (width: number) => Promise<Page>;

    constructor(waiter: Page, device: (width: number) => Promise<Page>) {
        this.waiter = waiter;
        this.device = device;
    }

    async seat(nicknames: string[], way: Way): Promise<GuestDevice[]> {
        const address = new Environment(process.env.E2E_PORT ?? '4362').scene('freeTable').path;
        await this.waiter.reload();
        const table = this.waiter.getByTestId('table').filter({ has: this.waiter.locator(`a[href$="${address}"]`) });
        await table.getByRole('button', { name: 'Abrir mesa' }).click();
        const pin = (await table.getByTestId('pin').textContent()) ?? '';
        expect(pin).toMatch(/^\d{4}$/);

        const guests: GuestDevice[] = [];
        for (const nickname of nicknames) {
            const guest = new GuestDevice(await this.device(375), new Hand(way));
            await guest.join(address, pin, nickname);
            guests.push(guest);
        }

        return guests;
    }
}
