import { Environment } from './support/environment';
import { Door } from './support/door';
import { expect, test } from './support/test';

test('a new item with options goes from the form to the phone of the guest, and archiving takes it away', async ({ signIn, device }) => {
    const manager = await signIn('gerente@seatpay.test');
    await manager.getByRole('button', { name: 'Novo item em Para comer' }).click();
    await expect(manager.getByRole('heading', { name: 'Novo item' })).toBeFocused();
    const name = `Pastel de feira ${Date.now()}`;
    await manager.getByLabel('Nome', { exact: true }).fill(name);
    await manager.getByLabel('Preço em reais').fill('0');
    await manager.getByRole('button', { name: 'Salvar item' }).click();
    await expect(manager.getByText('O preço precisa ser maior que zero.')).toBeVisible();

    await manager.getByLabel('Preço em reais').fill('18,50');
    await manager.getByRole('button', { name: 'Novo grupo de opções' }).click();
    await manager.getByLabel('Nome do grupo').fill('Recheio');
    await manager.getByLabel('Opção', { exact: true }).fill('Palmito');
    await manager.getByRole('button', { name: 'Salvar item' }).click();
    const record = manager.getByRole('button', { name });
    await expect(record).toContainText('R$ 18,50');

    const guest = await device(375);
    await guest.goto(new Environment(process.env.E2E_PORT ?? '4362').scene('freeTable').path);
    await expect(guest.getByText(name)).toBeVisible();

    await record.click();
    await manager.getByRole('button', { name: 'Arquivar item' }).click();
    await expect(record).toContainText('arquivado');
    await expect(record).toBeFocused();
    await guest.reload();
    await expect(guest.getByText(name)).toHaveCount(0);
});

test('a changed QR kills the old address', async ({ signIn, device }) => {
    const { path, table } = new Environment(process.env.E2E_PORT ?? '4362').scene('freeTable');
    const manager = await signIn('gerente@seatpay.test');
    await manager.goto('/gerencia/casa');
    await manager.getByRole('button', { name: table, exact: true }).click();
    manager.once('dialog', (dialog) => dialog.accept());
    await manager.getByRole('button', { name: 'Trocar o QR' }).click();
    await expect(manager.getByRole('button', { name: 'Trocar o QR' })).toHaveCount(0);

    const guest = await device(375);
    expect((await guest.request.get(path)).status()).toBe(404);
});

test('a new person enters on the own post, and stays out once disabled', async ({ signIn, device }) => {
    const manager = await signIn('gerente@seatpay.test');
    const email = `teca${Date.now()}@seatpay.test`;
    await manager.goto('/gerencia/casa');
    await manager.getByRole('button', { name: 'Nova pessoa' }).click();
    await manager.getByLabel('Nome', { exact: true }).fill('Teca');
    await manager.getByLabel('E-mail').fill(email);
    await manager.getByLabel('Posto', { exact: true }).selectOption('cashier');
    await manager.getByLabel(/^Senha/).fill('boteco-de-teste');
    await manager.getByRole('button', { name: 'Salvar pessoa' }).click();
    const record = manager.getByRole('button', { name: /^Teca/ }).last();
    await expect(record).toBeVisible();

    const cashier = await device(375);
    await new Door(cashier).enter(email);
    await expect(cashier).toHaveURL(/\/caixa$/);
    await expect(cashier.getByText('Trocar de posto')).toHaveCount(0);

    await record.click();
    manager.once('dialog', (dialog) => dialog.accept());
    await manager.getByRole('button', { name: 'Desativar pessoa' }).click();
    await expect(record).toContainText('desativada');
    expect((await cashier.request.get('/caixa')).status()).toBe(403);
});
