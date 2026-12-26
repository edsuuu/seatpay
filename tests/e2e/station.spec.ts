import { Salon } from './support/salon';
import { Stage } from './support/stage';
import { StationScreen } from './support/station';
import { expect, test } from './support/test';

test('a mixed order is split, and two screens finishing the same ticket move it once', async ({ signIn, device }) => {
    const salon = new Salon(await signIn('garcom@seatpay.test'), device);
    const [ana] = await salon.seat(['Ana'], 'touch');
    const [first, second, bar] = [
        new StationScreen(await signIn('cozinha@seatpay.test')),
        new StationScreen(await signIn('cozinha@seatpay.test')),
        new StationScreen(await signIn('bar@seatpay.test')),
    ];
    await ana.choose('Batata frita', [], 3);
    await ana.choose('Caipirinha');
    await ana.send();

    await expect(first.ticket(salon.tableName)).toContainText('3× Batata frita');
    await expect(first.ticket(salon.tableName)).not.toContainText('Caipirinha');
    await expect(bar.ticket(salon.tableName)).toContainText('1× Caipirinha');
    await expect(bar.ticket(salon.tableName)).not.toContainText('Batata frita');

    await first.start(salon.tableName);
    await second.lower(salon.tableName);
    await expect(second.ticket(salon.tableName).getByRole('button', { name: 'Pronto' })).toBeEnabled();
    await Promise.all([first.finish(salon.tableName), second.finish(salon.tableName)]);
    for (const screen of [first, second]) {
        await expect(screen.ticket(salon.tableName)).toHaveCount(0);
        await expect(screen.page.getByRole('alert').filter({ hasText: /\S/ })).toHaveCount(0);
    }
    await expect(ana.item('Batata frita').getByTestId('status')).toHaveText('pronto', { timeout: 6_000 });
    await salon.waiter.page.goto('/salao');
    await expect(salon.waiter.page.getByTestId('to-deliver').filter({ hasText: `${salon.tableName},` })).toHaveCount(1);
});

test('what the station marks as sold out shows up on the phone within five seconds', async ({ signIn, device }) => {
    const [ana] = await new Salon(await signIn('garcom@seatpay.test'), device).seat(['Ana'], 'touch');
    const bar = await signIn('bar@seatpay.test');
    await bar.getByRole('link', { name: /^Esgotados/ }).click();
    await expect(bar.getByRole('button', { name: 'Esgotou: Suco de laranja' })).toBeVisible();
    await bar.waitForLoadState();
    await bar.getByRole('button', { name: 'Esgotou: Suco de laranja' }).click();
    const juice = ana.page.locator('.dish').filter({ hasText: 'Suco de laranja' });
    await expect(juice).toContainText('esgotado', { timeout: 5_000 });
    await expect(bar.getByRole('button', { name: 'Voltou: Suco de laranja' })).toBeFocused();

    await bar.getByRole('button', { name: 'Voltou: Suco de laranja' }).click();
    await expect(juice).not.toContainText('esgotado', { timeout: 5_000 });
});

test('the rail walks by keyboard, one ticket at a time on the phone, and the page stays still', async ({ device, watcher }) => {
    const page = await device(375);
    await new Stage(watcher).open(page, 'kitchenOfThirty');
    const rail = page.getByRole('region', { name: 'Pedidos, do mais antigo para o mais novo' });
    await expect(page.getByTestId('ticket')).toHaveCount(30);

    for (const width of [320, 375]) {
        await page.setViewportSize({ width, height: 800 });
        await rail.evaluate((element) => element.scrollTo({ left: 0 }));
        const whole = (): Promise<number> => page.getByTestId('ticket').evaluateAll((tickets) => tickets.filter((ticket) => {
            const box = ticket.getBoundingClientRect();

            return box.left >= 0 && box.right <= window.innerWidth;
        }).length);
        await expect.poll(whole, `whole tickets at ${width}px`).toBe(1);

        await rail.focus();
        for (let presses = 0; presses < 6; presses++) {
            await page.keyboard.press('ArrowRight');
        }
        await expect.poll(() => rail.evaluate((element) => element.scrollLeft)).toBeGreaterThan(100);
        expect(await page.evaluate(() => [window.scrollX, document.documentElement.scrollWidth - document.documentElement.clientWidth])).toEqual([0, 0]);
    }

    const last = page.getByTestId('ticket').last().getByRole('button');
    await last.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Começar' })).toBeVisible();
    await expect(page.getByTestId('ticket').last()).toBeInViewport();
});
