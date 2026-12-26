<?php

declare(strict_types=1);

namespace App\Livewire\Manage;

use App\Domain\StaffRoleEnum;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesStaff;
use App\Models\DiningTable;
use App\Models\Station;
use App\Models\User;
use App\Services\Manage\HouseService;
use App\Services\Queries\ManageQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class House extends Component
{
    use GuardsActions;
    use IdentifiesStaff;

    #[Locked]
    public string $form = '';

    #[Locked]
    public int $recordId = 0;

    public string $name = '';

    public string $email = '';

    public string $role = '';

    public string $stationId = '';

    public string $password = '';

    public function newTable(): void
    {
        $this->show('table', 0);
    }

    public function editTable(int $tableId): void
    {
        $table = DiningTable::query()->findOrFail($tableId);
        $this->show('table', $table->id);
        $this->name = $table->name;
    }

    public function saveTable(): void
    {
        $this->editing('table');
        $data = $this->validate(
            ['name' => ['required', 'string', 'max:40', Rule::unique('dining_tables')->ignore($this->recordId)]],
            ['name.unique' => 'Já existe uma mesa com este nome.'],
        );
        $this->closeWhen($this->attempt(function () use ($data): void {
            $table = $this->recordId === 0 ? new DiningTable(['qr_token' => Str::random(32)]) : DiningTable::query()->findOrFail($this->recordId);
            $table->fill($data)->save();
        }));
    }

    public function renewQr(HouseService $houseService): void
    {
        $this->editing('table');
        $this->closeWhen($this->attempt(fn () => $houseService->renewQr($this->recordId)));
    }

    public function archiveTable(HouseService $houseService): void
    {
        $this->editing('table');
        $this->closeWhen($this->attempt(fn () => $houseService->archiveTable($this->recordId)));
    }

    public function restoreTable(): void
    {
        $this->editing('table');
        $this->closeWhen($this->attempt(fn () => DiningTable::query()->whereKey($this->recordId)->update(['is_active' => true])));
    }

    public function newStation(): void
    {
        $this->show('station', 0);
    }

    public function editStation(int $stationId): void
    {
        $station = Station::query()->findOrFail($stationId);
        $this->show('station', $station->id);
        $this->name = $station->name;
    }

    public function saveStation(HouseService $houseService): void
    {
        $this->editing('station');
        $data = $this->validate(['name' => ['required', 'string', 'max:40']]);
        $this->closeWhen($this->attempt(fn () => $this->recordId === 0
            ? $houseService->createStation($data['name'])
            : Station::query()->findOrFail($this->recordId)->update($data)));
    }

    public function deleteStation(HouseService $houseService): void
    {
        $this->editing('station');
        if ($this->attempt(fn () => $houseService->deleteStation($this->recordId))) {
            $this->recordId = 0;
            $this->closeForm();
        }
    }

    public function newPerson(): void
    {
        $this->show('person', 0);
        $this->role = StaffRoleEnum::Waiter->value;
    }

    public function editPerson(int $userId): void
    {
        $person = User::query()->findOrFail($userId);
        $this->show('person', $person->id);
        $this->name = $person->name;
        $this->email = $person->email;
        $this->role = $person->role->value;
        $this->stationId = (string) $person->station_id;
    }

    /**
     * Em quem já existe, senha em branco fica como está.
     */
    public function savePerson(HouseService $houseService): void
    {
        $this->editing('person');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($this->recordId)],
            'role' => ['required', Rule::enum(StaffRoleEnum::class)],
            'stationId' => ['nullable', 'required_if:role,'.StaffRoleEnum::Station->value, 'integer', 'exists:stations,id'],
            'password' => [$this->recordId === 0 ? 'required' : 'nullable', 'string', Password::min(12)],
        ]);
        $role = StaffRoleEnum::from($data['role']);
        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $role,
            'station_id' => $role === StaffRoleEnum::Station ? (int) $data['stationId'] : null,
        ];
        if ((string) $data['password'] !== '') {
            $attributes['password'] = $data['password'];
        }

        $this->closeWhen($this->attempt(fn () => $houseService->savePerson($this->recordId, $attributes, $this->staff())));
    }

    public function deactivatePerson(HouseService $houseService): void
    {
        $this->editing('person');
        $this->closeWhen($this->attempt(fn () => $houseService->deactivatePerson($this->recordId, $this->staff())));
    }

    public function activatePerson(): void
    {
        $this->editing('person');
        $this->closeWhen($this->attempt(fn () => User::query()->whereKey($this->recordId)->update(['is_active' => true])));
    }

    /**
     * O foco volta para o registro que se editava, ou para o alto da lista.
     */
    public function closeForm(): void
    {
        $target = $this->recordId === 0 ? 'list' : "{$this->form}-{$this->recordId}";
        $this->clear();
        $this->dispatch('focus-on', target: $target);
    }

    private function show(string $form, int $recordId): void
    {
        $this->clear();
        $this->form = $form;
        $this->recordId = $recordId;
        $this->dispatch('focus-on', target: 'editor');
    }

    /**
     * As ações confiam no registro aberto, então só valem no formulário dele.
     */
    private function editing(string $form): void
    {
        abort_unless($this->form === $form, 422);
    }

    private function clear(): void
    {
        $this->reset('form', 'recordId', 'name', 'email', 'role', 'stationId', 'password', 'notice');
        $this->resetValidation();
    }

    private function closeWhen(bool $isDone): void
    {
        if ($isDone) {
            $this->closeForm();
        }
    }

    public function render(ManageQuery $manageQuery): View
    {
        $tables = $manageQuery->tables();
        $people = $manageQuery->people();
        $record = match ($this->form) {
            'table' => $tables->find($this->recordId),
            'person' => $people->find($this->recordId),
            default => null,
        };

        return view('livewire.manage.house', [
            'tables' => $tables->map(fn (DiningTable $table): array => [
                'id' => $table->id,
                'name' => $table->name,
                'detail' => '',
                'mark' => match (true) {
                    ! $table->is_active => 'arquivada',
                    ! is_null($table->openSession) => 'aberta',
                    default => '',
                },
            ])->all(),
            'stations' => $manageQuery->stations()->map(fn (Station $station): array => [
                'id' => $station->id, 'name' => $station->name, 'detail' => '', 'mark' => '',
            ])->all(),
            'people' => $people->map(fn (User $person): array => [
                'id' => $person->id,
                'name' => $person->name,
                'detail' => $person->station->name ?? $person->role->label(),
                'mark' => $person->is_active ? '' : 'desativada',
            ])->all(),
            'roleNames' => array_column(array_map(fn (StaffRoleEnum $role): array => [$role->value, $role->label()], StaffRoleEnum::cases()), 1, 0),
            'stationNames' => $manageQuery->stations()->pluck('name', 'id')->all(),
            'isActive' => is_null($record) || $record->is_active,
        ]);
    }
}
