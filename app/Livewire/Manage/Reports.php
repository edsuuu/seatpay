<?php

declare(strict_types=1);

namespace App\Livewire\Manage;

use App\Livewire\Concerns\PrintsTapes;
use App\Models\DayClosing;
use App\Services\Queries\CashierQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Reports extends Component
{
    use PrintsTapes;

    private const int PAGE = 12;

    #[Locked]
    public int $limit = self::PAGE;

    public function more(): void
    {
        $this->limit += self::PAGE;
    }

    public function render(CashierQuery $cashierQuery): View
    {
        $closings = $cashierQuery->closings($this->limit + 1);

        return view('livewire.manage.reports', [
            'tapes' => $closings->take($this->limit)->map(fn (DayClosing $closing): array => $this->tape($closing))->all(),
            'hasMore' => $closings->count() > $this->limit,
        ]);
    }
}
