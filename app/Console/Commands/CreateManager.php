<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\StaffRoleEnum;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class CreateManager extends Command
{
    protected $signature = 'seatpay:create-manager {name} {email}';

    protected $description = 'Cria a primeira pessoa da gerência';

    /**
     * A senha é digitada, nunca argumento: argumento fica no histórico do terminal.
     */
    public function handle(): int
    {
        $data = [
            'name' => $this->argument('name'),
            'email' => $this->argument('email'),
            'password' => (string) $this->secret('Senha (12 caracteres ou mais)'),
        ];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', Password::min(12)],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        User::query()->create([...$data, 'role' => StaffRoleEnum::Manager]);
        $this->info('Gerente criado. Entre em '.route('login'));

        return self::SUCCESS;
    }
}
