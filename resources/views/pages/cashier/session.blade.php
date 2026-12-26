<x-layouts.staff title="Caixa">
    <div class="counter has-detail">
        <livewire:cashier.sessions :current-id="request()->route('tableSession')" />
        <livewire:cashier.session-detail :session-id="request()->route('tableSession')" />
    </div>
</x-layouts.staff>
