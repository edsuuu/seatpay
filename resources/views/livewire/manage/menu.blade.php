<div @class(['office', 'has-editor' => $form !== ''])>
    <div class="records">
        <header class="wall-head">
            <h2 data-focus="list" tabindex="-1">O que a casa serve</h2>
            <button class="button" type="button" wire:click="newCategory">Nova categoria</button>
        </header>
        @if ($categories === [])
            <section class="tab"><p>O cardápio está vazio. Comece por uma categoria, como "Para beber".</p></section>
        @else
            <div class="cards">
                @foreach ($categories as $category)
                    <section class="sheet has-teeth card" wire:key="category-{{ $category['id'] }}" aria-labelledby="category-{{ $category['id'] }}" data-testid="category">
                        <h3 id="category-{{ $category['id'] }}"><button class="card-title" type="button" data-focus="category-{{ $category['id'] }}" wire:click="editCategory({{ $category['id'] }})">{{ $category['name'] }}<span class="visually-hidden">, editar categoria</span></button></h3>
                        <x-ui.record-list :records="$category['items']" type="item" action="editItem" empty="Nenhum item ainda." />
                        <button class="button" type="button" wire:click="newItem({{ $category['id'] }})">Novo item<span class="visually-hidden"> em {{ $category['name'] }}</span></button>
                    </section>
                @endforeach
            </div>
        @endif
    </div>

    @if ($form !== '')
        <section class="sheet has-hole has-teeth editor" aria-labelledby="editor" wire:key="editor-{{ $form }}-{{ $recordId }}">
            @if ($form === 'category')
                <h2 class="tab-title" id="editor" data-focus="editor" tabindex="-1">{{ $recordId === 0 ? 'Nova categoria' : 'Categoria' }}</h2>
                <x-ui.notice :message="$notice" />
                @if ($stationNames === [])
                    <p>Crie uma estação na página Casa antes: toda categoria sai de uma.</p>
                @endif
                <form class="form" wire:submit="saveCategory" novalidate>
                    <x-ui.field label="Nome" name="name" maxlength="60" autocomplete="off" wire:model="name" />
                    <x-ui.select label="Quem prepara" name="stationId" :options="$stationNames" blank="Escolha a estação" wire:model="stationId" />
                    <x-ui.field label="Ordem no cardápio" name="position" type="number" inputmode="numeric" min="1" max="99" wire:model="position" />
                    <button class="button button-main" type="submit" wire:loading.attr="disabled" wire:target="saveCategory">Salvar categoria</button>
                </form>
                @if ($recordId > 0)
                    <button class="button" type="button" wire:click="archiveCategory" wire:confirm="Tirar do cardápio todos os itens desta categoria?">Arquivar todos os itens</button>
                    <button class="button" type="button" wire:click="deleteCategory" wire:confirm="Apagar esta categoria?">Apagar categoria vazia</button>
                @endif
            @else
                <h2 class="tab-title" id="editor" data-focus="editor" tabindex="-1">{{ $recordId === 0 ? 'Novo item' : 'Item' }}</h2>
                <x-ui.notice :message="$notice" />
                @if ($isArchived)
                    <p><x-ui.stamp size="small">arquivado</x-ui.stamp></p>
                @endif
                <form class="form" wire:submit="saveItem" novalidate>
                    <x-ui.field label="Nome" name="name" maxlength="80" autocomplete="off" wire:model="name" />
                    <x-ui.field label="Descrição" name="description" maxlength="200" autocomplete="off" wire:model="description" />
                    <x-ui.field label="Preço em reais" name="price" inputmode="decimal" placeholder="32,50" autocomplete="off" wire:model="price" />
                    <x-ui.select label="Categoria" name="categoryId" :options="$categoryNames" wire:model="categoryId" />
                    <x-ui.select label="Quem prepara" name="stationId" :options="$stationNames" blank="A estação da categoria" wire:model="stationId" />

                    @foreach ($groups as $groupIndex => $group)
                        <fieldset class="group" wire:key="group-{{ $groupIndex }}" data-testid="group">
                            <legend>Grupo de opções</legend>
                            <x-ui.field label="Nome do grupo" name="groups.{{ $groupIndex }}.name" maxlength="60" autocomplete="off" wire:model="groups.{{ $groupIndex }}.name" />
                            <div class="pair">
                                <x-ui.field label="Mínimo" name="groups.{{ $groupIndex }}.min" type="number" inputmode="numeric" min="0" max="20" wire:model="groups.{{ $groupIndex }}.min" />
                                <x-ui.field label="Máximo" name="groups.{{ $groupIndex }}.max" type="number" inputmode="numeric" min="1" max="20" wire:model="groups.{{ $groupIndex }}.max" />
                            </div>
                            @foreach ($group['options'] ?? [] as $optionIndex => $option)
                                <div class="option" wire:key="option-{{ $groupIndex }}-{{ $optionIndex }}" data-testid="option">
                                    <x-ui.field label="Opção" name="groups.{{ $groupIndex }}.options.{{ $optionIndex }}.name" maxlength="60" autocomplete="off" wire:model="groups.{{ $groupIndex }}.options.{{ $optionIndex }}.name" />
                                    <x-ui.field label="Acréscimo" name="groups.{{ $groupIndex }}.options.{{ $optionIndex }}.price" inputmode="decimal" autocomplete="off" wire:model="groups.{{ $groupIndex }}.options.{{ $optionIndex }}.price" />
                                    <button class="button" type="button" wire:click="removeOption({{ $groupIndex }}, {{ $optionIndex }})">Tirar opção</button>
                                </div>
                            @endforeach
                            <div class="pair">
                                <button class="button" type="button" wire:click="addOption({{ $groupIndex }})">Mais uma opção</button>
                                <button class="button" type="button" wire:click="removeGroup({{ $groupIndex }})">Tirar o grupo</button>
                            </div>
                        </fieldset>
                    @endforeach
                    <button class="button" type="button" wire:click="addGroup">Novo grupo de opções</button>
                    <button class="button button-main" type="submit" wire:loading.attr="disabled" wire:target="saveItem">Salvar item</button>
                </form>
                @if ($recordId > 0 && $isArchived)
                    <button class="button" type="button" wire:key="restore" wire:click="restoreItem">Voltar ao cardápio</button>
                @elseif ($recordId > 0)
                    <button class="button" type="button" wire:key="archive" wire:click="archiveItem">Arquivar item</button>
                @endif
            @endif
            <button class="button" type="button" wire:key="close" wire:click="closeForm">Sair sem salvar</button>
        </section>
    @endif
</div>
