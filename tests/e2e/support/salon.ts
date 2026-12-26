import type { Page } from '@playwright/test';
import { Environment } from './environment';
import { GuestDevice } from './guest-device';
import { Hand, type Way } from './hand';
import { Waiter } from './waiter';

export class Salon {
    readonly waiter: Waiter;
    tableName = '';
    private readonly device: (width: number) => Promise<Page>;

    constructor(waiter: Page, device: (width: number) => Promise<Page>) {
        this.waiter = new Waiter(waiter);
        this.device = device;
    }

    async seat(nicknames: string[], way: Way, scene = 'freeTable'): Promise<GuestDevice[]> {
        const { path, table } = new Environment(process.env.E2E_PORT ?? '4362').scene(scene);
        this.tableName = table;
        await this.waiter.visit(table);
        const pin = await this.waiter.open();

        const guests: GuestDevice[] = [];
        for (const nickname of nicknames) {
            const guest = new GuestDevice(await this.device(375), new Hand(way));
            await guest.join(path, pin, nickname);
            guests.push(guest);
        }

        return guests;
    }
}
