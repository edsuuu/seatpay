<?php

declare(strict_types=1);

namespace App\Services\Manage;

use App\Domain\BusinessRuleException;
use App\Domain\StaffRoleEnum;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Str;

final readonly class HouseService
{
    /**
     * O endereço antigo deixa de existir. Com comanda aberta, quem está na mesa perderia a tela de pagar.
     *
     * @throws BusinessRuleException
     */
    public function renewQr(int $tableId): void
    {
        $this->changeFreeTable($tableId, ['qr_token' => Str::random(32)]);
    }

    /**
     * @throws BusinessRuleException
     */
    public function archiveTable(int $tableId): void
    {
        $this->changeFreeTable($tableId, ['is_active' => false]);
    }

    /**
     * O identificador do endereço nasce do nome e não muda mais, para não quebrar tela já aberta.
     */
    public function createStation(string $name): Station
    {
        $slug = Str::limit(Str::slug($name), 34, '');
        if ($slug === '' || Station::query()->where('slug', $slug)->exists()) {
            $slug = mb_ltrim("{$slug}-".Str::lower(Str::random(5)), '-');
        }

        return Station::query()->create(['name' => $name, 'slug' => $slug]);
    }

    /**
     * @throws BusinessRuleException
     */
    public function deleteStation(int $stationId): void
    {
        $isUsed = MenuCategory::query()->where('station_id', $stationId)->exists()
            || MenuItem::query()->where('station_id', $stationId)->exists()
            || User::query()->where('station_id', $stationId)->exists()
            || OrderItem::query()->where('station_id', $stationId)->exists();
        if ($isUsed) {
            throw new BusinessRuleException('Esta estação tem categoria, item, pessoa ou pedido. Mude o que for dela antes; com pedido feito, ela fica no histórico.');
        }

        Station::query()->whereKey($stationId)->delete();
    }

    /**
     * Ninguém tira a si mesmo da gerência, então a casa nunca fica sem gerente.
     *
     * @param  array{name: string, email: string, role: StaffRoleEnum, station_id: ?int, password?: string}  $attributes
     *
     * @throws BusinessRuleException
     */
    public function savePerson(int $userId, array $attributes, User $manager): User
    {
        if ($userId === $manager->id && $attributes['role'] !== StaffRoleEnum::Manager) {
            throw new BusinessRuleException('Você não pode tirar a si mesmo da gerência. Peça a outra pessoa da gerência.');
        }

        $person = $userId === 0 ? new User : User::query()->findOrFail($userId);
        $person->fill($attributes)->save();

        return $person;
    }

    /**
     * @throws BusinessRuleException
     */
    public function deactivatePerson(int $userId, User $manager): void
    {
        if ($userId === $manager->id) {
            throw new BusinessRuleException('Você não pode desativar a si mesmo.');
        }

        User::query()->whereKey($userId)->update(['is_active' => false]);
    }

    /**
     * A condição vai no UPDATE: mesa que abre no meio do caminho não é tocada.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws BusinessRuleException
     */
    private function changeFreeTable(int $tableId, array $changes): void
    {
        if (DiningTable::query()->whereKey($tableId)->whereDoesntHave('openSession')->update($changes) === 0) {
            throw new BusinessRuleException('A mesa está com comanda aberta. Feche a comanda antes.');
        }
    }
}
