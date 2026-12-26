import { type APIResponse, expect, type Page } from '@playwright/test';

type Snapshot = { data: Record<string, unknown>; memo: { name: string } };

export class Forger {
    private readonly page: Page;

    constructor(page: Page) {
        this.page = page;
    }

    async call(component: string, method: string, params: unknown[], swap: Record<string, unknown> = {}): Promise<APIResponse> {
        const { signed, address, token } = await this.page.evaluate((name) => {
            const snapshots = [...document.querySelectorAll('[wire\\:snapshot]')].map((element) => element.getAttribute('wire:snapshot') ?? '');
            const script = document.querySelector('script[data-update-uri]');

            return {
                signed: snapshots.find((snapshot) => (JSON.parse(snapshot) as Snapshot).memo.name === name) ?? null,
                address: script?.getAttribute('data-update-uri') ?? '',
                token: script?.getAttribute('data-csrf') ?? '',
            };
        }, component);
        expect(signed, `${component} is on the page`).not.toBeNull();

        const snapshot = JSON.parse(signed ?? '') as Snapshot;
        Object.assign(snapshot.data, swap);
        const isUntouched = Object.keys(swap).length === 0;

        return this.page.request.post(address, {
            headers: { 'X-Livewire': '1', 'Accept': 'application/json' },
            data: {
                _token: token,
                components: [{ snapshot: isUntouched ? signed : JSON.stringify(snapshot), updates: {}, calls: [{ method, params, path: '' }] }],
            },
        });
    }
}
