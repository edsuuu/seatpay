<?php

declare(strict_types=1);

namespace App\Livewire\Manage;

use App\Services\Payments\QrCodeService;
use App\Services\Queries\ManageQuery;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Uma etiqueta por mesa ativa, para imprimir em A4 e recortar.
 */
final class QrSheet extends Component
{
    public function render(ManageQuery $manageQuery, QrCodeService $qrCodeService): View
    {
        $labels = [];
        foreach ($manageQuery->activeTables() as $table) {
            $address = route('table.show', $table->qr_token);
            $labels[] = ['id' => $table->id, 'name' => $table->name, 'address' => $address, 'qr' => $qrCodeService->svg($address)];
        }

        return view('livewire.manage.qr-sheet', ['labels' => $labels]);
    }
}
