<div @class(['office', 'has-editor' => $form !== ''])>
    <div class="records">
        <header class="wall-head">
            <h2 data-focus="list" tabindex="-1">A casa</h2>
            <a class="button" href="{{ route('manage.qr-sheet') }}">Folha de QR</a>
        </header>
        <div class="cards">
            <section class="sheet has-teeth card" aria-labelledby="tables">
                <h3 id="tables">Mesas</h3>
                <x-ui.record-list :records="$tables" type="table" action="editTable" empty="Nenhuma mesa ainda." />
                <button class="button" type="button" wire:click="newTable">Nova mesa</button>
            </section>
            <section class="sheet has-teeth card" aria-labelledby="people">
                <h3 id="people">Equipe</h3>
                <x-ui.record-list :records="$people" type="person" action="editPerson" empty="Ninguém ainda." />
                <button class="button" type="button" wire:click="newPerson">Nova pessoa</button>
            </section>
            <section class="sheet has-teeth card" aria-labelledby="stations">
                <h3 id="stations">Estações</h3>
                <x-ui.record-list :records="$stations" type="station" action="editStation" empty="Nenhuma estação ainda." />
                <button class="button" type="button" wire:click="newStation">Nova estação</button>
            </section>
        </div>
    </div>

    @if ($form !== '')
        <section class="sheet has-hole has-teeth editor" aria-labelledby="editor" wire:key="editor-{{ $form }}-{{ $recordId }}">
            <h2 class="tab-title" id="editor" data-focus="editor" tabindex="-1">{{ ['table' => 'Mesa', 'station' => 'Estação', 'person' => 'Pessoa'][$form] }}</h2>
            <x-ui.notice :message="$notice" />
            @if ($form === 'table')
                <form class="form" wire:submit="saveTable" novalidate>
                    <x-ui.field label="Nome" name="name" maxlength="40" autocomplete="off" wire:model="name" />
                    <button class="button button-main" type="submit" wire:loading.attr="disabled" wire:target="saveTable">Salvar mesa</button>
                </form>
                @if ($recordId > 0)
                    <button class="button" type="button" wire:click="renewQr" wire:confirm="Trocar o QR? A etiqueta colada na mesa para de funcionar na hora.">Trocar o QR</button>
                    @if ($isActive)
                        <button class="button" type="button" wire:key="archive" wire:click="archiveTable" wire:confirm="Arquivar esta mesa?">Arquivar mesa</button>
                    @else
                        <button class="button" type="button" wire:key="restore" wire:click="restoreTable">Voltar a usar a mesa</button>
                    @endif
                @endif
            @elseif ($form === 'station')
                <form class="form" wire:submit="saveStation" novalidate>
                    <x-ui.field label="Nome" name="name" maxlength="40" autocomplete="off" wire:model="name" />
                    <button class="button button-main" type="submit" wire:loading.attr="disabled" wire:target="saveStation">Salvar estação</button>
                </form>
                @if ($recordId > 0)
                    <button class="button" type="button" wire:click="deleteStation" wire:confirm="Apagar esta estação?">Apagar estação</button>
                @endif
            @else
                <form class="form" wire:submit="savePerson" novalidate>
                    <x-ui.field label="Nome" name="name" maxlength="80" autocomplete="off" wire:model="name" />
                    <x-ui.field label="E-mail" name="email" type="email" autocomplete="off" wire:model="email" />
                    <x-ui.select label="Posto" name="role" :options="$roleNames" wire:model="role" />
                    <x-ui.select label="Estação, para quem é da cozinha ou do bar" name="stationId" :options="$stationNames" blank="Nenhuma" wire:model="stationId" />
                    <x-ui.field label="{{ $recordId === 0 ? 'Senha, 12 letras ou mais' : 'Senha nova, se for trocar' }}" name="password" type="password" autocomplete="new-password" wire:model="password" />
                    <button class="button button-main" type="submit" wire:loading.attr="disabled" wire:target="savePerson">Salvar pessoa</button>
                </form>
                @if ($recordId > 0 && $isActive)
                    <button class="button" type="button" wire:key="deactivate" wire:click="deactivatePerson" wire:confirm="Desativar esta pessoa? Ela sai do sistema no próximo toque.">Desativar pessoa</button>
                @elseif ($recordId > 0)
                    <button class="button" type="button" wire:key="activate" wire:click="activatePerson">Ativar de novo</button>
                @endif
            @endif
            <button class="button" type="button" wire:key="close" wire:click="closeForm">Sair sem salvar</button>
        </section>
    @endif
</div>
