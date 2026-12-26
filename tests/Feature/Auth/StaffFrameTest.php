<?php

declare(strict_types=1);

use App\Domain\StaffRoleEnum;
use Tests\Support\House;

test('only the manager sees the switch of posts', function (): void {
    House::build();

    $this->actingAs(House::staff(StaffRoleEnum::Manager))->get(route('floor.tables'))
        ->assertSee('Trocar de posto')
        ->assertSeeHtml('aria-current="page"');
    $this->actingAs(House::staff(StaffRoleEnum::Waiter))->get(route('floor.tables'))->assertDontSee('Trocar de posto');
});
