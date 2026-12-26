import { expect, test } from '@playwright/test';
import { Door } from '../support/door';
import { GuestDevice } from '../support/guest-device';
import { Hand } from '../support/hand';
import { SlowHand } from '../support/slow-hand';
import { StationScreen } from '../support/station';
import { Studio } from '../support/studio';
import { Waiter } from '../support/waiter';

const ORDERS: [string, string, string, string][] = [
    ['Mesa 1', 'Nina', 'Peixe na telha', 'Limonada com hortelã'],
    ['Mesa 2', 'Ravi', 'Torresmo de rolo', 'Suco de laranja'],
    ['Mesa 3', 'Olga', 'Moqueca de banana', 'Pastel de queijo'],
    ['Mesa 5', 'Joca', 'Arroz de costela', 'Água com gás'],
    ['Mesa 6', 'Dora', 'Sanduíche de berinjela', 'Pudim de leite'],
];

test('stills and film of a table, on the sample night', async ({ browser }, testInfo) => {
    const studio = new Studio(browser, testInfo.outputPath('footage'));
    const waiterPage = await studio.page(1280, 800);
    await new Door(waiterPage).enter('garcom@seatpay.test');
    const waiter = new Waiter(waiterPage);

    await waiter.visit('Mesa 4');
    const [address, pin] = [await waiter.address(), await waiter.pin()];
    const phone = await studio.page(390, 750, 2);
    await phone.goto(address);
    await phone.evaluate(() => document.fonts.ready.then(() => null));
    await studio.still(phone, 'entry');
    const duda = new GuestDevice(phone, new Hand('touch'));
    await duda.join(address, pin, 'Duda');
    await duda.openMenu();
    const sandwich = duda.dish('Sanduíche de pernil');
    await sandwich.locator('> summary').click();
    await sandwich.getByLabel('Ciabatta').check();
    await sandwich.getByLabel('Queijo').check();
    await expect(sandwich.getByRole('button', { name: 'Pôr na comanda' })).toContainText('39,00');
    await sandwich.evaluate((element) => window.scrollTo(0, element.getBoundingClientRect().top + window.scrollY - 20));
    await studio.still(phone, 'choosing');
    await sandwich.getByRole('button', { name: 'Pôr na comanda' }).click();
    await expect(phone.getByTestId('cart-line')).toBeVisible();
    await duda.send();

    for (const [table, nickname, ...dishes] of ORDERS) {
        await waiter.visit(table);
        const code = await waiter.open();
        const guest = new GuestDevice(await studio.page(390, 750), new Hand('touch'));
        await guest.join(await waiter.address(), code, nickname);
        for (const dish of dishes) {
            await guest.choose(dish);
        }
        await guest.send();
        await guest.page.close();
    }

    const kitchenPage = await studio.page(1600, 640);
    await new Door(kitchenPage).enter('cozinha@seatpay.test');
    const kitchen = new StationScreen(kitchenPage);
    await kitchen.start('Mesa 1');
    await expect(kitchen.ticket('Mesa 1').getByRole('button', { name: 'Pronto' })).toBeEnabled();
    await studio.still(kitchenPage, 'rail');
    await kitchen.finish('Mesa 1');
    await expect(kitchen.ticket('Mesa 1')).toHaveCount(0);

    await phone.goto(address);
    await phone.evaluate(() => window.scrollTo(0, 0));
    await expect(phone.getByTestId('tab-item').first()).toBeVisible();
    await phone.getByTestId('tab-item').last().evaluate((element) => element.scrollIntoView({ block: 'end' }));
    await studio.still(phone, 'following');
    await waiterPage.goto('/salao');
    await expect(waiterPage.getByTestId('to-deliver').first()).toBeVisible();
    await studio.still(waiterPage, 'floor');
    const cashierPage = await studio.page(1280, 800);
    await new Door(cashierPage).enter('caixa@seatpay.test');
    await cashierPage.getByTestId('session').getByRole('link', { name: 'Mesa 4', exact: true }).click();
    await expect(cashierPage.getByRole('heading', { name: 'Mesa 4', exact: true })).toBeVisible();
    await studio.still(cashierPage, 'cashier');

    const bar = new StationScreen(await studio.page(1280, 800));
    await new Door(bar.page).enter('bar@seatpay.test');
    const [desk, stove, anaPage, caioPage] = [await studio.filmed(1280, 800), await studio.filmed(1280, 800), await studio.filmed(390, 800), await studio.filmed(390, 800)];
    await new Door(desk).enter('garcom@seatpay.test');
    await new Door(stove).enter('cozinha@seatpay.test');
    const hand = new SlowHand();
    const [ana, caio] = [new GuestDevice(anaPage, hand), new GuestDevice(caioPage, hand)];
    const table = 'Mesa 7';
    const filmedWaiter = new Waiter(desk);

    await studio.film('O garçom abre a Mesa 7 e recebe o código.', [desk], async () => {
        await desk.waitForTimeout(1_000);
        await hand.press(filmedWaiter.table(table).getByRole('link'));
        await hand.press(desk.getByRole('button', { name: 'Abrir mesa' }));
        await filmedWaiter.pin();
        await desk.waitForTimeout(1_800);
    });

    const [door, code] = [await filmedWaiter.address(), await filmedWaiter.pin()];
    await Promise.all([anaPage.goto(door), caioPage.goto(door)]);
    await Promise.all([anaPage, caioPage].map((page) => page.evaluate(() => document.fonts.ready.then(() => null))));
    await studio.film('Ana e Caio entram pelo QR e pedem, cada um no seu celular.', [anaPage, caioPage], async () => {
        await anaPage.waitForTimeout(800);
        await Promise.all([ana.join(door, code, 'Ana'), caio.join(door, code, 'Caio')]);
        await Promise.all([ana.choose('Bife acebolado', ['Ao ponto']), caio.choose('Sanduíche de pernil', ['Ciabatta'])]);
        await Promise.all([ana.send(), caio.send()]);
        await Promise.all([anaPage, caioPage].map((page) => page.evaluate(() => window.scrollTo({ top: 0, behavior: 'smooth' }))));
        await anaPage.waitForTimeout(2_500);
    });

    await expect(stove.getByTestId('ticket').filter({ hasText: table })).toHaveCount(2);
    await studio.film('A cozinha desce cada comanda do trilho, começa e marca pronto.', [stove], async () => {
        for (const nickname of ['Ana', 'Caio']) {
            const ticket = stove.getByTestId('ticket').filter({ hasText: table }).filter({ hasText: nickname });
            await hand.press(ticket.getByRole('button', { name: table, exact: true }));
            await hand.press(ticket.getByRole('button', { name: 'Começar' }));
            await hand.press(ticket.getByRole('button', { name: 'Pronto' }));
            await expect(ticket).toHaveCount(0);
        }
        await stove.waitForTimeout(800);
    });

    await waiter.visit(table);
    for (const dish of ['Bife acebolado', 'Sanduíche de pernil']) {
        await waiterPage.getByRole('button', { name: `Entregue: ${dish}` }).click();
    }
    for (const guest of [ana, caio]) {
        await expect(guest.page.getByTestId('status').first()).toHaveText('entregue');
        await guest.stub(guest === ana ? 'Ana' : 'Caio').evaluate((element) => element.scrollIntoView({ block: 'center' }));
    }
    await studio.film('Os dois pagam ao mesmo tempo, cada um o seu canhoto. O Pix é simulado.', [anaPage, caioPage], async () => {
        await anaPage.waitForTimeout(1_200);
        await Promise.all([ana.pay('Ana', /^Pagar R\$/), caio.pay('Caio', /^Pagar R\$/)]);
        await anaPage.waitForTimeout(2_000);
        await Promise.all([ana.answer('Pagar no simulador'), caio.answer('Pagar no simulador')]);
        await expect(anaPage.getByTestId('paid-stamp')).toBeVisible();
        await expect(caioPage.getByTestId('paid-stamp')).toBeVisible();
    });
    await studio.film('A comanda fecha sozinha: nada falta, e a mesa volta a ficar livre.', [anaPage, caioPage], async () => {
        await Promise.all([anaPage, caioPage].map((page) => page.evaluate(() => window.scrollTo({ top: 0, behavior: 'smooth' }))));
        await anaPage.waitForTimeout(2_500);
        await Promise.all([anaPage, caioPage].map((page) => page.getByTestId('stub').last().evaluate((element) => element.scrollIntoView({ behavior: 'smooth', block: 'end' }))));
        await expect(anaPage.getByTestId('due')).toHaveText('R$ 0,00');
        await anaPage.waitForTimeout(3_500);
    });

    expect(await studio.cut()).toBeGreaterThan(20);
});

test('first fold of the page, as the visitor sees it', async ({ browser }) => {
    const studio = new Studio(browser, '');
    const page = await studio.page(1440, 900);
    await page.goto('http://127.0.0.1:4367/');
    await expect(page.getByRole('button', { name: 'Pausar o rasgo' })).toBeDisabled();
    await page.screenshot({ path: 'docs/evidence/design/site/first-fold-1440x900.webp', type: 'webp', quality: 85 });
    await studio.close();
});
