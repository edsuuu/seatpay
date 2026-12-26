# seatpay: arquitetura

Leia antes `docs/objetivo.md`. Os números de critério citados aqui são os de lá.

## Stack

Versões conferidas em 23 e 24/12/2026 no Packagist e no npm, travadas sem `^` nem `*`.

| Peça | Versão | Para quê |
|---|---|---|
| PHP | 8.4 | exigido pelo Pest 5 |
| Laravel | 13.49.0 | aplicação |
| Livewire | 4.4.13 | todas as telas, em classe com view separada |
| `bacon/bacon-qr-code` | 3.1.1 | QR da mesa e do Pix simulado, em SVG |
| Tailwind e `@tailwindcss/vite` | 4.3.5 | CSS, com os tokens da ficha expostos por `@theme inline` |
| Vite e `laravel-vite-plugin` | 8.4.5 e 3.2.2 | build |
| SQLite | 3.54 | desenvolvimento e testes locais |
| PostgreSQL | 18.7 | corrida neste Mac, com os binários de `@embedded-postgres/darwin-arm64` 18.7.0-beta.19 (MIT, só em `tools/pg/`), iniciados por PHP; no CI, serviço PostgreSQL 18 |
| MySQL | 8.4 | só no CI: a corrida e as restrições do banco passam nele desde a execução 51915284491; a suíte inteira nunca rodou em MySQL |
| Pest, Larastan, Pint | 5.5.0, 3.16.0, 1.33.0 | teste, análise e estilo |
| Playwright | 1.66.1 | teste de navegador, prints e vídeo, no Chromium, no Firefox e no WebKit. A pasta de navegadores desta máquina já tem `chromium-1260`, `firefox-1589`, `webkit-2413` e `ffmpeg-1013`. No CI: `npx playwright install --with-deps` |
| `@axe-core/playwright` | 4.14.1 (MPL-2.0), só nos testes | contraste e regras AA medidos na tela pronta |
| `@fontsource/alfa-slab-one`, `@fontsource/courier-prime` | 5.3.1 (OFL-1.1) | origem dos WOFF2 das duas fontes da ficha, copiados para `public/fonts/` com o `OFL.txt` |
| `lucide-static` | 1.96.0 (ISC) | origem dos SVG dos ícones, copiados como componentes Blade, com a licença no `NOTICE` |

Fica de fora: Fortify (só a equipe entra, e é uma tela), Reverb, Redis, fila, pacote de permissão, Filament e SDK de provedor. O motivo de cada um está em "Decisões". Nada além desta tabela entra sem registro em `docs/decisions/`.

## Linguagens

- **PHP** no produto e em toda ferramenta: comando do Artisan, script do Composer, teste do Pest ou arquivo PHP em `tools/`.
- **TypeScript** só nos testes do Playwright (`tests/e2e/**`), inclusive prints e vídeo.
- **JavaScript** só o que roda no navegador (`resources/js/**`).
- Nenhum script em shell, Node ou Python. O `tools/pg/package.json` não tem código: só trava o pacote com os binários do PostgreSQL.
- **Em inglês**: pastas, arquivos (também em `docs/`, `site/` e evidências), classes, funções, variáveis, tabelas, colunas, valores gravados no banco, testes e os nomes dos casos, scripts do Composer e do npm, comandos e opções, chaves de configuração, variáveis de ambiente, jobs do CI, nomes de rota e texto de log.
- **Em português**: os documentos de nome fixado pelo programa (`docs/objetivo.md`, `arquitetura.md`, `plano.md`, `decisoes.md`, `validacao.md`), o que a pessoa lê na tela, o conteúdo dos documentos, comentário e o caminho da URL (`/m/{qr_token}`, `/cozinha`, `/salao`, `/caixa`, `/gerencia`).

## Módulos

```
app/Domain/      PHP puro, sem Laravel
  Money                 formata centavos; nenhum float
  EqualSplit            parts(valor, n): partes inteiras, as primeiras levam o centavo que sobra;
                        recusa valor menor que n, então nunca devolve parte zero
  OptionSelection       confere grupos (mínimo, máximo, dono) e devolve o preço da unidade
  TablePin              gera e compara o código de 4 dígitos
  GuestMark             a marca de cada pessoa na comanda: a inicial, ou o menor começo do
                        apelido que não se repete entre os apelidos da comanda
  BillSummary           total, pago, em andamento (pagamento ou estorno em curso), falta e os
                        canhotos (um por pessoa e o da mesa), a partir das linhas
  ItemStatusEnum, PaymentStatusEnum, PaymentMethodEnum, StaffRoleEnum, com as transições permitidas
app/Services/    Regra com transação e Eloquent
  Tables/SessionLock            única porta para mudar dinheiro: trava a comanda, roda o trabalho e,
                                no fim, confere "zerou, fecha" (closeIfSettled)
  Tables/TableSessionService    abrir, entrar com código, gerar outro código, remover aparelho, fechar
  Orders/OrderService           fazer pedido (do carrinho do aparelho ou das linhas do garçom), cancelar item
  Cart/CartService              carrinho do aparelho, na tabela cart_lines: pôr, mudar, tirar, ler
  Kitchen/KitchenService        começar, pronto e esgotado (sempre com a estação de quem age), entregue
  Bill/BillService              ler a conta (resumo, canhotos e o que dá para pagar), marcar unidade
                                como sua, dividir por igual, desfazer
  Payments/PaymentService       iniciar, aplicar o estado do provedor, cancelar (quem iniciou ou o caixa),
                                estornar em duas etapas, estornar aprovação tardia, conciliar
  Closing/DayClosingService     fechar o dia e montar o relatório
  Menu/MenuService              cardápio pronto para a comanda do cliente e para o garçom
  Manage/                       só o que tiver regra (trocar o QR, desativar pessoa); o resto da gerência é CRUD direto
  Queries/                      leituras só de tela que as tarefas de tela precisarem; nunca gravam
app/Gateways/Payments/   Fronteira externa
  PaymentGatewayInterface       createPixCharge, findCharge, findChargeByReference, cancelCharge,
                                refundCharge, parseWebhook. createPixCharge e refundCharge são idempotentes
                                pela referência: repetir devolve a mesma cobrança e o mesmo estorno
  FakeGateway                   o provedor simulado, com a tabela fake_charges só dele
  ChargeData, WebhookEventData  o que entra e sai da fronteira
app/Livewire/    Telas finas, que só chamam Services
  Guest/      Tab (a comanda: entrada, itens, recibo), Menu (cardápio e linhas a enviar),
              Stubs (o pé: canhotos, dividir e pagar)
  Station/    Board (o trilho), SoldOut
  Floor/      Tables (a grade), TableDetail, OrderEntry
  Cashier/    Sessions (a tabela), SessionDetail, DayClosing
  Manage/     Menu (página Cardápio), House (página Casa: mesas, folha de QR, estações, equipe),
              Reports (página Relatórios)
  Auth/Login, Simulator/Pix
app/Http/        WebhookController, ClosingExportController; middlewares: cabeçalhos de segurança
                 (CSP com nonce), aparelho na comanda (EnsureGuestAtTable, pelo cookie do aparelho),
                 papel da equipe
app/Providers/   liga a interface de pagamento ao provedor do config e recusa o simulado em produção
app/Console/     seatpay:create-manager, seatpay:demo, seatpay:reconcile (a cada minuto), seatpay:site
routes/          web, table, station, floor, cashier, manage, payments, console
tools/pg/        package.json (só trava o pacote dos binários) e race.php, que sobe o PostgreSQL,
                 roda a corrida e encerra
tools/leftovers.php   confere portas e processos que sobraram
tests/           Unit, Feature, Race, Release e e2e (fluxos por área, screens.spec.ts, media/)
site/            página estática, sem build
```

Regra de dependência: `Domain` não importa nada de fora. `Services` usa `Domain`, modelos e a interface do provedor. `Livewire` e `Http` só chamam `Services`, com uma exceção: o cadastro simples da gerência (`Livewire/Manage/**`: criar, editar e arquivar mesa, categoria, item, opção, estação e pessoa) valida no componente e usa o modelo direto, porque um serviço ali seria camada sem uso. O que tiver regra vai para `Services/Manage/`. A interface de pagamento existe por pedido do dono ("mesma interface de um provedor real") e é a única do projeto. A T1 a cria com os três métodos que o fio usa (`createPixCharge`, `findCharge`, `parseWebhook`); a T3 acrescenta os outros.

## Dados

Dinheiro é sempre `integer` com sinal, em coluna terminada em `_cents`. Os valores de situação e de papel são gravados em inglês.

| Tabela | O que guarda | Garantia no banco |
|---|---|---|
| `users` | equipe: nome, e-mail, senha, `role` (`manager`, `waiter`, `cashier`, `station`), `station_id` quando o papel é estação, `is_active` | e-mail único |
| `stations` | Cozinha, Bar | `slug` único |
| `menu_categories` | nome, ordem, estação padrão | |
| `menu_items` | categoria, estação (ou a da categoria), nome, descrição, `price_cents`, `is_available` (falso = esgotado), `is_active` | `CHECK price_cents > 0` |
| `option_groups`, `options` | grupo por item com `min_select` e `max_select`; opção com `price_delta_cents` | `CHECK price_delta_cents >= 0` |
| `dining_tables` | nome ("Mesa 12"), `qr_token` aleatório de 32 caracteres, `is_active` | `qr_token` único |
| `table_sessions` | a comanda: mesa, `status` (`open`, `closed`), `pin`, `failed_pin_attempts`, `bill_version`, quem abriu e fechou, `total_cents` e `paid_cents` gravados ao fechar, `day_closing_id` | `open_table_id` único: igual à mesa enquanto aberta, nulo depois. É o que impede duas comandas abertas na mesma mesa nos três bancos. `CHECK (day_closing_id IS NULL OR status = 'closed')`: comanda aberta nunca está num fechamento |
| `guests` | aparelho na comanda: apelido, `token_hash` (SHA-256 do segredo que fica no cookie do aparelho), `revoked_at` | `token_hash` único; apelido único por comanda |
| `cart_lines` | carrinho do aparelho antes do envio: aparelho, item, opções escolhidas (JSON de ids), observação, quantidade | `CHECK quantity > 0` |
| `orders` | um envio: comanda, aparelho ou garçom, `client_token`, `request_hash` (SHA-256 das linhas enviadas) | `client_token` único |
| `order_items` | **uma linha por unidade**: pedido, comanda, item, estação, `line` (linha dentro do pedido), nome e opções copiados, observação, `price_cents`, `status`, `guest_id` (de quem é a unidade; nulo quando o garçom lançou), quem cancelou e por quê, `bill_split_id`, `payment_id` | `CHECK price_cents > 0`; `CHECK` de que `bill_split_id` e `payment_id` não vêm juntos; as duas chaves estrangeiras sem `ON DELETE SET NULL` nem `CASCADE` |
| `bill_splits` | divisão por igual: comanda, número de partes, valor dividido | |
| `bill_shares` | parte da divisão (um canhoto igual): valor, `payment_id` | `CHECK amount_cents > 0`; parte que chegaria a zero é apagada, nunca gravada |
| `payments` | comanda, aparelho ou caixa, meio (`pix`, `cash`, `card`), `amount_cents`, `status`, `client_token`, `request_hash` (SHA-256 do que foi pedido para pagar), `reference`, `provider_charge_id`, `expires_at`, quem cancelou, quem estornou e por quê, `late_approved_at` (aprovação que chegou depois de encerrado), `refunded_at` | `client_token` e `reference` únicos; `CHECK amount_cents > 0` |
| `payment_events` | avisos recebidos, com `processed_at` nulo até aplicar | único `(provider, event_key)` |
| `fake_charges` | cobranças do provedor simulado; o `id` é um texto aleatório de 32 caracteres, que vira o `provider_charge_id` e o endereço do simulador | `reference` único |
| `day_closings` | quem e quando, comandas, itens vendidos e cancelados, bruto, por meio, estornado | |

**Quem cria o quê.** A T1 cria as tabelas que o fio usa: `users`, `stations`, `menu_categories`, `menu_items`, `option_groups`, `options`, `dining_tables`, `table_sessions`, `guests`, `cart_lines`, `orders`, `order_items`, `payments`, `payment_events` e `fake_charges`, com as colunas e as garantias que o fio usa. A T3 cria, por migração nova, `bill_splits`, `bill_shares` e `day_closings`, e acrescenta `order_items.bill_split_id`, `table_sessions.day_closing_id` e as colunas de cancelamento e estorno de `payments`, com os `CHECK` de cada uma. Não há congelamento do esquema: mudança depois da T1 é migração nova, com o motivo registrado (decisão 23).

`CHECK`: o construtor de esquema do Laravel não tem. Em PostgreSQL e MySQL entra com `ALTER TABLE ... ADD CONSTRAINT`; no SQLite, que não aceita isso depois de criada a tabela, entra como gatilho `BEFORE INSERT/UPDATE` com `RAISE(ABORT)`. Um ajudante só, criado na T1, escreve a forma certa para cada banco, e um teste tenta violar cada regra. O MySQL recusa `CHECK` sobre coluna usada em ação referencial de chave estrangeira, então `bill_split_id` e `payment_id` (em `order_items` e em `bill_shares`) e `day_closing_id` têm chave estrangeira sem `ON DELETE SET NULL` e sem `CASCADE`: quem solta a unidade ou a parte é o código, com `UPDATE` explícito dentro da trava.

Não há coluna de saldo na comanda aberta. Total, pago e falta saem sempre das linhas (`BillService`), então não existe contador para sair de sincronia. `total_cents` e `paid_cents` só são gravados uma vez, ao fechar, para o relatório.

**Nada que importa mora na sessão do Laravel** (decisão 16). O `Store::save()` do Laravel 13.49.0 regrava a sessão inteira no fim de toda requisição, sem conferir se mudou; com telas em consulta periódica, uma requisição que começou antes e terminou depois desfaz o que a outra gravou.

- **Aparelho**: ao entrar com o código, o servidor gera um segredo aleatório, grava o SHA-256 em `guests.token_hash` e manda o segredo num cookie próprio (`seatpay_guest`: cifrado pelo Laravel, `HttpOnly`, `SameSite=Lax`, `Secure` em produção). O cookie é escrito uma vez, só na resposta da entrada; nenhuma outra requisição o regrava.
- **Carrinho do aparelho**: tabela `cart_lines`. Cada "adicionar" é um `INSERT` e cada mudança é um `UPDATE` de uma linha, então duas abas não se atropelam. O envio lê e apaga o carrinho na mesma transação que cria o pedido.
- **Carrinho do garçom**: estado do componente `Floor/OrderEntry`, numa tela só; as linhas vão na requisição.
- **`client_token`**: propriedade travada (`#[Locked]`) do componente que envia (carrinho ou pagamento), gerada ao montar a tela e trocada depois de cada envio concluído. Toque duplo e reenvio depois de resposta perdida levam o mesmo token; outra aba tem o seu.
- A sessão do Laravel fica só com o que o framework põe: o CSRF e o login da equipe. Um teste de arquitetura falha se `app/Livewire/Guest` ou `app/Services` escrever na sessão.

## O modelo da conta

Cada centavo da comanda pertence, a todo momento, a exatamente uma coisa que pode ser paga:

- uma **unidade livre** (`order_items` sem divisão e sem pagamento), ou
- uma **parte** de uma divisão por igual (`bill_shares`).

Um pagamento é um conjunto dessas coisas, e o valor dele é a soma delas. Não existe pagamento "de um valor solto".

**De quem é a unidade** (decisão 18). A unidade pedida pelo celular é de quem pediu (`order_items.guest_id`); a lançada pelo garçom nasce sem dono. Enquanto a unidade está livre, qualquer aparelho da comanda pode marcá-la como sua com um toque. Marcar não muda dinheiro: muda só qual canhoto a soma. O canhoto de uma pessoa é a soma das unidades livres dela, e as unidades sem dono formam o canhoto da mesa.

- **Pagar o meu canhoto**: reivindica as unidades livres da pessoa.
- **Por igual**: `BillService` pega as unidades livres daquele momento, de todos os donos, marca todas com a divisão e cria N partes com `EqualSplit::parts`. O pé passa a mostrar N canhotos iguais, e cada aparelho pega um. Item pedido depois fica como unidade livre, fora da divisão, no canhoto de quem pediu, e a tela diz isso.
- **Pagar a mesa toda**: reivindica todas as unidades livres e todas as partes sem dono.

Estados do pagamento: `pending`, `approved` e `refunding` são **vivos**: seguram as unidades e partes que reivindicaram. Os encerrados são `declined`, `expired`, `canceled` e `refunded`. Quando um pagamento encerra, tudo o que ele reivindicava volta a ficar livre.

`refunding` é o estorno em curso (decisão 17): o caixa pediu, o provedor ainda não confirmou. Na conta, o que ele segura aparece como "em andamento", junto com o que está em pagamento. A exceção é o `refunding` de aprovação tardia (`late_approved_at` preenchido): o pagamento já tinha encerrado e soltado tudo, então ele não segura nada e só registra o dinheiro que precisa voltar.

Valores zero não existem no modelo:

- item e unidade têm preço maior que zero (`CHECK`); item de R$ 0,00 fica para a versão com cortesia;
- dividir por igual é recusado quando o valor é menor que N centavos;
- cancelar item dentro de uma divisão: o preço dele sai das partes em aberto, que são redivididas entre si; se sobrar menos centavos que partes em aberto, ficam tantas partes quantos centavos; parte que chegaria a zero é apagada; se o preço for maior que a soma das partes em aberto, o cancelamento é recusado; divisão que fica sem nenhum item é desfeita.

A comanda fecha quando não há unidade livre, nem parte sem dono, nem unidade ou parte presa a pagamento `pending` ou `refunding`, e existe pelo menos um pagamento `approved`. Essa conferência (`closeIfSettled`) mora num ponto só: a `SessionLock` a executa no fim de todo trabalho feito em comanda aberta. Assim a comanda fecha tanto quando o último pagamento é aprovado quanto quando o garçom cancela o último item que faltava pagar. Comanda sem nenhum pagamento aprovado (vazia, ou com tudo cancelado) é fechada à mão. Como o fechamento olha as linhas dentro da trava, item novo nunca fica de fora: ou entrou antes e impede o fechamento, ou chega depois e é recusado com "a comanda fechou".

## Fluxo

```
garçom abre a mesa → TableSessionService.open → comanda aberta, código de 4 dígitos
cliente lê o QR → /m/{qr_token} → a comanda da mesa, com o cardápio (público)
  → código + apelido → TableSessionService.join → guest criado, cookie do aparelho
  → carrinho (cart_lines) → "Enviar pedido" → OrderService.place, dentro da SessionLock:
       1. client_token já usado: carrinho vazio (já consumido) ou mesmo request_hash
          → devolve o pedido que existe; conteúdo diferente → recusa com aviso e
          a tela recebe token novo. Nunca devolve pedido antigo como sucesso de conteúdo novo
       2. lê o carrinho dentro da trava e confere cada linha no banco: item ativo e
          não esgotado, opções, quantidade
       3. qualquer problema → não cria nada e diz qual
       4. grava o pedido e uma order_items por unidade, com o preço calculado no servidor
          e o aparelho como dono, e apaga as linhas do carrinho que leu, na mesma transação
estação (consulta a cada 3 s) → uma comanda por pedido e estação no trilho → Começar → Pronto
garçom → "Para levar" → Entregue
cliente (consulta a cada 4 s) → a comanda com a inicial e a situação de cada item, e os canhotos no pé
  → toca numa unidade livre → BillService.claimItem, dentro da SessionLock: a unidade passa a ser dele
  → escolhe: o meu canhoto, um canhoto igual ou a mesa toda → PaymentService.start, dentro da SessionLock:
       1. client_token já usado: mesmo request_hash → devolve o pagamento que existe;
          diferente → recusa com aviso
       2. recalcula o valor pelas linhas; diferente do que a tela mostrou → "a conta mudou"
       3. grava o pagamento pendente e reivindica cada coisa com UPDATE condicional
  → fora da trava: FakeGateway.createPixCharge(reference, valor, vencimento)
  → o canhoto fica "pagando", com o QR e o copia e cola do simulado, consultando a cada 2 s
  → aviso assinado → WebhookController → payment_events → PaymentService.sync:
       lê o estado no provedor e aplica dentro da SessionLock
         aprovado: pending → approved; closeIfSettled: nada mais a pagar → comanda fecha, mesa livre
         recusado, vencido, cancelado: encerra e solta o que reivindicava
         aprovado com o pagamento já encerrado: estorno automático (decisão 17)
  → o canhoto ganha o carimbo "pago"; com a conta em zero, a comanda inteira vira o recibo
caixa → comandas abertas → recebe em dinheiro ou maquininha (PaymentService.start já aprovado),
        estorna (approved → refunding → refunded), cancela Pix pendente de cliente,
        cancela item, fecha comanda sem saldo
caixa → fechamento do dia → DayClosingService.close (decisão 13) → relatório e CSV
```

Situação da unidade: `received → preparing → ready → delivered`, e `canceled` a partir de qualquer uma enquanto a unidade não estiver em pagamento nem paga. Cada mudança é `UPDATE ... WHERE status = <de>`; zero linhas afetadas quer dizer que outra tela já mudou. "Começar" e "Pronto" levam também `AND station_id = <estação de quem age>`, e "esgotado" confere a estação do item (a dele ou a da categoria): o Bar não muda nada da Cozinha, nem mandando o identificador direto.

## Decisões

**1. Trava da comanda: `UPDATE` na linha da sessão como primeira instrução da transação.**
`SessionLock::run($sessionId, $work)` abre a transação, roda `UPDATE table_sessions SET bill_version = bill_version + 1 WHERE id = ? AND status = 'open'` e só então executa o trabalho. No PostgreSQL e no MySQL a linha fica travada até o commit; no SQLite a transação é `IMMEDIATE` e trava a escrita do banco. Zero linhas: a comanda fechou. Pedido, cancelamento, marcação de dono, divisão, início e resultado de pagamento, estorno e fechamento da comanda passam por ela, e nenhuma chama a rede lá dentro. No fim do trabalho, ainda dentro da transação, ela roda `closeIfSettled`. Existe uma segunda entrada, `SessionLock::runEvenIfClosed`, com o mesmo `UPDATE` sem o filtro de `status`: trava a linha da comanda aberta ou fechada, não roda `closeIfSettled` e só é usada pelo estorno da aprovação tardia, que não mexe em item nem reabre a comanda.
Alternativas: `lockForUpdate()` (no SQLite não trava nada, e o teste local passaria sem provar); só `UPDATE` condicional em contadores de saldo (funciona para um número, mas a divisão e o fechamento precisam ler várias linhas de forma consistente); isolamento serializável (exige repetir a transação e muda por banco); trava no Redis (mais um serviço, e a trava pode vencer no meio).
Motivo: uma regra só, igual nos três bancos. A reivindicação continua condicional (`WHERE payment_id IS NULL`, conferindo as linhas afetadas), como segunda barreira para quem esquecer a trava. Provado no protótipo (`docs/prototype/README.md`): 40 processos em SQLite e PostgreSQL 18.7, e a versão ingênua cobrou a mesma conta até 40 vezes.

**2. Uma linha por unidade.**
Três chopes viram três `order_items`. Alternativa: linha com quantidade mais uma tabela de unidades (mais uma tabela e duas fontes para o total) ou quantidade paga parcial (reintroduz conta de saldo). Motivo: pagar por item vira reivindicar linhas inteiras, e a soma é exata. A estação agrupa por `line` para mostrar "3× Chope". `ponytail:` até 20 unidades por linha e 50 por pedido; se um dia a casa vender em volume, a saída é a tabela de unidades.

**3. Divisão por igual é uma foto das unidades livres, não um valor.**
Alternativa: pagamento de valor solto sobre o saldo. Rejeitada: depois de alguém pagar "um terço", as unidades continuariam parecendo não pagas para quem paga o próprio canhoto, e as duas formas se atropelariam. Com a foto, por item e por igual convivem (quem sai mais cedo paga os seus; o resto divide o que sobrou) e todo pagamento sabe o que cobre. Custo aceito: item pedido depois da divisão fica fora dela e é pago à parte ou numa nova divisão.

**4. Aviso do provedor é gatilho, não verdade.**
O aviso só diz "olhe a cobrança X". `PaymentService::sync` lê o estado no provedor e aplica. Alternativa: confiar no corpo do aviso (quebra com aviso fora de ordem). Motivo: a ordem de chegada deixa de importar, e o mesmo código serve ao aviso, à tela que consulta e à conciliação. `payment_events` guarda o aviso com `processed_at` nulo e só marca depois de aplicar: repetido já aplicado responde 200; falha na consulta responde 5xx para o provedor reenviar. Quem impede a aplicação dupla é o `UPDATE ... WHERE status = 'pending'`.

**5. Sem cobrança dupla em cinco pontos.**
(a) `client_token` único no pagamento, nascido no componente do pé da comanda (propriedade travada): toque duplo e reenvio devolvem o mesmo pagamento; outra aba tem outro token e para na reivindicação condicional, e a tela mostra o pagamento em andamento do aparelho. Token repetido pedindo outra coisa (`request_hash` diferente) é recusado. (b) Reivindicação condicional dentro da trava: dois aparelhos nunca levam a mesma unidade ou parte. (c) `reference` (`seatpay-<id>`) vai ao provedor como chave de idempotência: repetir a criação devolve a mesma cobrança, e a cobrança cuja resposta se perdeu é achada por `findChargeByReference`. (d) Pagamento só é solto depois que o provedor confirma um estado final (recusado, vencido, cancelado); vencido aqui, primeiro cancela lá. Provedor fora do ar: continua pendente. (e) Aprovação que chega para pagamento já encerrado, o que só acontece se o provedor quebrar o contrato, é estornada sozinha e registrada, com a comanda aberta ou fechada (decisão 17).

**6. A mesa só pede com comanda aberta pelo salão e código de 4 dígitos.**
O QR impresso é fixo e só identifica a mesa. Alternativas: QR novo a cada comanda (exige imprimir ou o garçom mostrar a tela a cada mesa); aprovação do garçom para cada aparelho (atrito a cada pessoa que chega); só o QR (quem fotografou pede de casa). Motivo: o código muda a cada comanda, cabe na cabeça e aparece na tela de quem já entrou, para os amigos entrarem. Contra força bruta: 8 erros seguidos bloqueiam a entrada daquela comanda até o garçom gerar outro código (contador com `UPDATE ... SET failed_pin_attempts = failed_pin_attempts + 1`), e 5 **erros** por minuto por comanda e endereço recebem 429 até o minuto virar. Só o erro conta: código certo não consome o limite, porque a mesa inteira sai pelo mesmo endereço do Wi-Fi da casa. A primeira versão contava tentativas por endereço e barraria o sexto amigo a entrar no mesmo minuto. O código fica em texto no banco porque o garçom precisa vê-lo e ele morre com a comanda. O garçom remove aparelho, e o código muda na mesma trava, para a pessoa removida não voltar com o que viu; quem já entrou continua e vê o novo. O gerente troca o `qr_token`.

**7. A comanda fecha sozinha quando zera.**
Alternativa: ficar "quitada" até o garçom fechar. Motivo: o código morre junto com a conta e a mesa libera sem depender de ninguém. Quem quiser pedir mais chama o garçom, que abre outra. Itens ainda não entregues continuam na estação e em "Para levar". A conferência é uma só (`closeIfSettled`, na `SessionLock`) e vale para qualquer caminho que zere a conta: aprovação do último pagamento ou cancelamento do último item em aberto. Comanda sem nenhum pagamento aprovado é fechada à mão.

**8. Tempo real por consulta periódica (`wire:poll`).**
Alternativa: Reverb com WebSocket (mais um processo para subir, vigiar e proteger). Motivo: uma casa tem dezenas de telas, não milhares, e 2 a 5 s de atraso servem para comanda. `ponytail:` teto na casa de algumas centenas de aparelhos consultando ao mesmo tempo; a saída é trocar a consulta por eventos do Reverb, sem mexer nos serviços.

**9. Só Pix no celular; dinheiro e maquininha no caixa.**
Alternativa: cartão no celular. Exige o SDK de um provedor para o número do cartão nunca passar pelo servidor, e a v1 só tem o simulado. Motivo: nenhum dado de cartão existe no sistema.

**10. Provedor simulado com o contrato de um real.**
`FakeGateway` guarda as cobranças em `fake_charges`, que nenhuma outra classe lê. A tela `/simulador/pix/{charge}` faz o papel do banco do cliente: pagar, recusar, deixar vencer. O `{charge}` é o identificador aleatório de 32 caracteres, não um número em sequência, para ninguém aprovar a cobrança dos outros trocando o endereço. Com `APP_ENV=production` e o provedor `fake`, a aplicação lança erro ao subir ("simulated provider in production; configure a real provider or set SEATPAY_DEMO=true"), a não ser que `SEATPAY_DEMO=true` esteja no ambiente; um teste cobre os dois casos. O aviso sai assinado (`X-Signature: t=<segundos>,v1=<HMAC-SHA256 de "t.corpo">`, tolerância de 5 minutos) e é entregue por dentro da aplicação, passando pela rota de verdade. `ponytail:` entrega por dentro porque o servidor embutido do PHP pode ter um processo só; um provedor real chama pela rede. O simulado tem três modos de teste, que nascem na T3: "cobra e derruba a resposta", "aprova depois de cancelado" e "fora do ar no estorno".

**11. Entrada da equipe sem Fortify.**
Uma tela com `Auth::attempt`, limite de tentativas e papel em `users.role`. Não há cadastro aberto nem recuperação por e-mail: o gerente cria a pessoa e redefine a senha. Alternativa: Fortify (traz cadastro, recuperação e dois fatores que a v1 não usa).

**12. Cardápio sem foto.**
A identidade é a comanda de papel: o cardápio é uma lista escrita. Alternativa: envio de imagem (validação, armazenamento e 24 fotos de exemplo que não podem ser quadrado cinza). Fica para depois.

**13. Fechamento do dia: marca primeiro, confere depois e soma só o que marcou.**
`DayClosingService::close` faz tudo numa transação, nesta ordem e sem nenhuma leitura antes da marcação:

1. cria a linha de `day_closings`;
2. `UPDATE table_sessions SET day_closing_id = ? WHERE status = 'closed' AND day_closing_id IS NULL`. Zero linhas: desfaz e avisa que não há comanda fechada para fechar, ou que outro caixa acabou de fechar;
3. depois de marcar, confere se há comanda `open`, pagamento `pending` ou pagamento `refunding` (inclusive o de aprovação tardia em comanda já fechada). Havendo, desfaz tudo e lista quais;
4. calcula totais, itens e pagamentos só das comandas com aquele `day_closing_id` e grava na linha do fechamento.

Comanda que abre ou fecha depois do passo 2 não foi marcada e fica para o fechamento seguinte. O banco garante o resto: o `CHECK (day_closing_id IS NULL OR status = 'closed')` não deixa comanda aberta dentro de fechamento, e a coluna única garante que cada comanda está em um fechamento ou em nenhum. Dois caixas ao mesmo tempo: o segundo espera as linhas do primeiro, não marca nenhuma, desfaz e avisa.
A primeira versão conferia antes e marcava depois, sem filtrar a situação: uma mesa aberta entre a conferência e a marcação entrava no fechamento ainda aberta, e o que ela pagasse à noite não entraria em fechamento nenhum. A `SessionLock` não cobre isso, porque trava uma comanda, não a casa.
Alternativas: uma trava da casa inteira, numa linha que toda abertura de mesa também atualiza (poria todas as mesas em fila atrás do caixa, e o filtro na marcação resolve com o que o banco já garante); fechar só o que já fechou, sem recusar com mesa aberta (o faturamento de uma noite se dividiria em dois relatórios).

**14. CSP com nonce e Livewire em `csp_safe`, desde a primeira tarefa.**
Apelido e observação são texto do cliente que aparece na tela da equipe. O Blade escapa; a CSP é a segunda barreira. O modo padrão do Livewire exige `unsafe-eval`; o `csp_safe` existe na 4.4.13 e já roda em outro projeto desta máquina. O teste de navegador falha com qualquer violação no console.

**15. Projeto único por casa.**
Sem multi-inquilino. Uma instalação, um restaurante.

**16. Carrinho, token e aparelho fora da sessão do Laravel.**
O primeiro plano guardava carrinho, `client_token` e `guest_id` na sessão. Conferido no framework instalado (13.49.0, `Illuminate\Session\Store::save`): a sessão inteira é regravada no fim de cada requisição. A consulta de 4 s começa, "Enviar" grava carrinho vazio e token novo, a consulta termina e devolve o carrinho antigo e o token antigo; a pessoa acrescenta uma cerveja, envia, o servidor vê o token antigo e devolve o pedido antigo como sucesso. A cerveja nunca chega ao bar. A mesma corrida apagaria o `guest_id` logo depois da entrada.
Escolhido: aparelho em cookie próprio, carrinho em `cart_lines`, token no componente e `request_hash` no pedido e no pagamento (ver "Dados"). Alternativa: bloqueio de sessão do Laravel (`->block()`) na rota de atualização do Livewire. Rejeitada: põe em fila todas as requisições do aparelho, inclusive a consulta de 2 s do canhoto em pagamento; depende de um cache com trava atômica; não cobre as rotas `GET`; e deixa o defeito a um esquecimento de distância. Com o estado fora da sessão, não há o que perder.

**17. Estorno em duas etapas, com o estado `refunding`.**
Estornar é devolver dinheiro no provedor (rede, fora da trava) e soltar itens aqui (dentro da trava). Sem estado intermediário, as duas ordens quebram: devolver antes e a comanda fechar no meio deixa o pagamento "aprovado" com o dinheiro devolvido; marcar antes e o provedor cair cobra os itens de novo sem ter devolvido.
- **Estorno pelo caixa** (Pix aprovado, comanda aberta): dentro da `SessionLock`, `UPDATE payments SET status = 'refunding' ... WHERE id = ? AND status = 'approved'` (zero linhas: outro caixa já pediu). O pagamento continua segurando o que cobria, então a comanda não fecha, nem sozinha nem à mão, e o dia não fecha. Fora da trava, `refundCharge(reference)`, idempotente. Confirmado, de novo dentro da trava: `refunding → refunded` e solta os itens. Falhou: fica `refunding`; `seatpay:reconcile` repete a cada minuto e o caixa tem "conferir agora".
- **Dinheiro e maquininha**: não há provedor. `approved → refunded` e a soltura acontecem na mesma trava; quem devolve o dinheiro é o caixa.
- **Aprovação tardia** (o provedor aprova um pagamento `declined`, `expired` ou `canceled`): o pagamento já soltou tudo e a comanda pode ter fechado. Dentro de `SessionLock::runEvenIfClosed`: `status = 'refunding'`, `late_approved_at = agora`, sem reivindicar nada. Fora da trava, `refundCharge`. Confirmado: `refunded`. Falhou: a conciliação repete. Como o pagamento nunca volta a `approved`, o pago não passa do total em nenhum momento.
Alternativa: estornar só com a comanda aberta e deixar a aprovação tardia para o caixa resolver à mão. Rejeitada: é dinheiro de cliente parado na conta da casa sem registro.

**18. Cada unidade tem dono, e o canhoto é a soma do dono.**
A ficha de design mostra a inicial de quem pediu em cada item e um canhoto por pessoa no pé da comanda, com o botão de pagar no canhoto. O primeiro plano tinha uma tela de conta com caixinhas para marcar. Ficou: `order_items.guest_id` guarda o dono; tocar numa unidade livre passa a unidade para quem tocou (`BillService::claimItem`, dentro da `SessionLock`, com `UPDATE ... WHERE payment_id IS NULL AND bill_split_id IS NULL`); o canhoto soma as unidades livres do dono. O modelo do dinheiro não muda: pagar o canhoto continua sendo reivindicar unidades inteiras. A marca de cada pessoa sai de `GuestMark`: a inicial ou, quando duas pessoas começam com a mesma letra, o menor começo do apelido que não se repete; por isso o apelido é único na comanda, comparado sem acento e sem diferença de maiúscula.
Alternativa: unidade só de quem pediu, sem poder passar. Rejeitada: o garçom lança pedido pela mesa, e essas unidades precisam de um caminho para o canhoto de alguém. Alternativa: pedir permissão ao dono atual. Rejeitada: é uma mesa de conhecidos, a mudança aparece para todos em até 5 s e o dono pode tocar de volta. Quem decide o dinheiro é o `PaymentService::start`, que recalcula dentro da trava e avisa "a conta mudou".

**19. Dois temas, pelo sistema do aparelho.**
Os tokens claro e escuro são os da ficha. O tema entra por `prefers-color-scheme`, em variáveis CSS; claro é o padrão. A folha de QR impressa sai sempre no claro. `ponytail:` sem botão de tema; a tela da cozinha segue o sistema do tablet. Se a casa pedir para fixar o tema de uma tela, entra um botão que grava a escolha no navegador.

**20. Uma lista de telas, dois usos.**
Cada área tem um arquivo `tests/e2e/screens/<group>.json` com as telas dela: rota, quem entra e o estado (vazio, cheio, erro, texto longo). `tests/e2e/screens.spec.ts` percorre essa lista na matriz do critério 32 e confere o que reprova; `tests/e2e/media/shots.spec.ts` percorre a mesma lista para tirar os prints. O título de cada caso começa por `<group>/<screen>`, para rodar um grupo só com `--grep`. Tela fora da lista não tem teste nem print, e a T8 confere que toda rota de tela está em alguma lista. Grupos: `guest`, `auth`, `simulator`, `station`, `floor`, `cashier`, `manage` e `site`.
Alternativa: um teste de layout escrito à mão por tela. Rejeitada: a matriz tem 72 combinações por tela e o que se confere é sempre o mesmo.

**21. Navegador pesado no CI, leve no Mac.**
A matriz completa (três motores, seis larguras, dois temas, com e sem movimento reduzido) roda no job `browser` do CI. Neste Mac, sem ventoinha, roda só o spec da tarefa, no Chromium, com `--workers=1`, e um passe curto por motor quando a tarefa pede. Desde 25/12/2026 nenhum navegador roda neste Mac: tudo o que é de tela roda no CI, e o resultado está em `docs/validacao.md`.

**22. Corrida com processos de verdade, e PostgreSQL iniciado por PHP.**
`tests/Race/` lança processos PHP que carregam a aplicação e chamam os serviços reais, contra SQLite em arquivo e PostgreSQL. Sem `RefreshDatabase` e sem `:memory:`, que escondem a disputa. O PostgreSQL deste Mac é iniciado por `tools/pg/race.php`: cria a pasta de dados num temporário feito por ele, chama `native/bin/initdb` e `native/bin/pg_ctl start` do pacote `@embedded-postgres/darwin-arm64` na porta 4361, roda a corrida, e no `finally` chama `pg_ctl stop -m fast`, confere a porta e o PID e apaga só a pasta que criou. MySQL e PostgreSQL de serviço rodam no CI.
Alternativa: o pacote `embedded-postgres`, em Node, como no protótipo. Rejeitada: seria Node como ferramenta. Esse caminho em PHP ainda não foi executado: é a primeira coisa que a T3 faz, e se os binários não subirem ela registra o erro, segue com SQLite e escreve o PostgreSQL local como não testado.

**23. O esquema cresce por migração nova.**
A T1 cria só as tabelas do fio. A T3 cria o resto por migração nova. Depois disso, quem precisar de coluna ou tabela registra o motivo em `docs/decisions/T<n>.md`, e só a T3 e a T8 criam migração. A T3 pode corrigir uma migração da T1 que não rode em PostgreSQL, porque nada foi publicado ainda.
O primeiro plano congelava `database/**` na T1, com o esquema inteiro. Rejeitado na revisão: a T1 ficava grande demais e um erro de esquema ficava preso.

**24. A página usa o CSS da comanda do produto.**
Os tokens (`resources/css/tokens.css`) e os componentes da comanda (`resources/css/tab.css`: tira de papel, item, canhoto, carimbo, rasgo) são CSS puro sobre variáveis, sem diretiva do Tailwind. `seatpay:site` copia esses dois arquivos e as fontes para `site/css/` e `site/fonts/`; um teste do grupo `release` falha se a cópia estiver diferente. A comanda da primeira dobra é HTML escrito à mão em `site/index.html`, com as mesmas classes. Assim a página não tem build e não desenha uma segunda comanda.
Alternativa: gerar `site/index.html` inteiro a partir do Blade. Rejeitada: vira um passo de build escondido.

## Segurança

- **Fronteira do cliente**: toda ação confere, no servidor, que o aparelho do cookie `seatpay_guest` (comparado pelo SHA-256 em `guests.token_hash`) pertence a uma comanda aberta e não foi removido. Identificadores vindos da tela (unidade, parte, pagamento) são conferidos contra a comanda do aparelho. Propriedade pública do Livewire é tratada como entrada.
- **Preço e valor** saem do banco. O navegador manda só identificadores, quantidades e o valor que viu, usado apenas para avisar que a conta mudou.
- **Código da mesa**: `random_int`, comparação com `hash_equals`, bloqueio por comanda e limite de erros por comanda e endereço (decisão 6). O endereço só é o do cliente se os proxies confiáveis estiverem configurados (ver "Portas e ambiente").
- **Equipe**: rotas com `auth` e `can:` por papel, fechadas por padrão. Um teste percorre a matriz inteira. Papel não basta na estação: o `KitchenService` recebe a estação de quem age e a põe no `WHERE`.
- **Aviso de pagamento**: HMAC com segredo em `.env`, carimbo de tempo com tolerância, evento único. Rota fora do CSRF e com limite de requisições.
- **Entrada de texto**: apelido até 20 caracteres, observação até 140, validados e escapados.
- **Cabeçalhos**: CSP com nonce, `X-Content-Type-Options`, `Referrer-Policy`, `frame-ancestors 'none'`. Cookie de sessão `HttpOnly`, `SameSite=Lax` e `Secure` em produção.
- **Simulador**: a tela só existe com o provedor `fake`, com identificador aleatório no endereço, e a faixa "pagamento simulado" não pode ser desligada nesse modo. Em produção o provedor `fake` só sobe com `SEATPAY_DEMO=true` (decisão 10).
- **CSV do fechamento**: todo texto vindo de pessoa (apelido, motivo, nome) que comece por `=`, `+`, `-`, `@`, tabulação ou retorno de carro sai com apóstrofo na frente. Valores em centavos saem como número.
- **Dados pessoais**: só o apelido. Nenhum CPF, telefone ou e-mail de cliente.
- **Registro**: um canal, `seatpay`, com mensagem fixa em inglês e nível, exceção no contexto, segredo e assinatura mascarados. O histórico de dinheiro é a própria tabela `payments`; cancelamento e estorno guardam quem fez e o motivo.

## Falhas

| Falha | O que acontece |
|---|---|
| Banco ocupado (SQLite) | `busy_timeout` de 5 s; estourou, a ação é desfeita, registrada, e a tela pede para tentar de novo |
| Provedor fora do ar ao criar a cobrança | o pagamento fica pendente; a conciliação procura pela referência; depois de 60 s sem achar, cancela e solta |
| Aviso perdido | o canhoto em pagamento consulta a cada 2 s; `seatpay:reconcile` relê os pendentes e repete os estornos em curso a cada minuto; abrir a comanda relê até 3 pendentes vencidos, então não depende do agendador |
| Provedor fora do ar ao vencer | nada é solto; a tela mostra "pagamento em andamento" com o nome de quem iniciou; o caixa tem "conferir agora" |
| Quem iniciou o Pix sumiu (bateria, foi embora) | o caixa cancela o pagamento pendente pelo mesmo caminho do cliente: cancela no provedor e só solta depois da confirmação; fica gravado quem cancelou. Aí recebe em dinheiro |
| Provedor fora do ar no estorno | o pagamento fica `refunding`: segura os itens, a comanda e o dia não fecham; a conciliação repete e o caixa tem "conferir agora". Nada é cobrado de novo antes de a devolução confirmar |
| Estorno disputando com a aprovação do último pagamento | o `refunding` entrou primeiro: a aprovação não fecha a comanda; entrou depois: o estorno acha a comanda fechada e é recusado antes de qualquer chamada ao provedor |
| Aprovação tardia com a comanda já fechada | estorno automático gravado com a trava que aceita comanda fechada, sem tocar em item; a conciliação repete até confirmar |
| Fechar o dia enquanto uma mesa abre, paga ou fecha | a marcação só pega comanda já fechada; a que abriu ou fechou depois fica para o fechamento seguinte; havendo comanda aberta na conferência, o fechamento é desfeito e a tela lista quais (decisão 13) |
| Duas pessoas tocam na mesma unidade, ou alguém toca enquanto o dono paga | a marcação é condicional e passa pela trava: vale a primeira; quem pagava recebe "a conta mudou" se o valor diferir |
| Consulta periódica em curso durante o envio ou a entrada | nada se perde: carrinho, token e aparelho não estão na sessão (decisão 16) |
| Cliente sem internet ao enviar | o Livewire avisa que está sem conexão; o carrinho está no banco, o token está na tela e o reenvio usa o mesmo token |
| Cookie apagado no meio da refeição | a pessoa entra de novo com o código e outro apelido e vira outro aparelho; os itens já pedidos continuam na comanda, no canhoto do apelido antigo, e ela toca neles para trazê-los; o carrinho não enviado fica com o aparelho antigo |
| Pedido chega com a comanda fechada | recusado com "a comanda fechou, chame o garçom" |
| Duas telas da estação marcam "pronto" | só a primeira muda |
| Servidor reinicia | todo o estado está no banco |
| Agendador parado | só atrasa a conciliação; o caminho da tela cobre |

Limite conhecido: pagamento pendente ou em estorno cujo provedor nunca volta segura as unidades dele e impede o fechamento do dia. A v1 não tem "forçar cancelamento" nem "dar o estorno por feito", porque seriam o caminho para a cobrança dupla e para a devolução que não aconteceu. O cancelamento pelo caixa não é isso: ele passa pelo provedor e espera a confirmação. Outro limite: estorno automático confirmado depois do fechamento do dia não entra na fita daquele dia; fica em `payments` e no registro.

## Portas e ambiente

Só em `127.0.0.1`.

| Porta | Uso |
|---|---|
| 4360 | servidor de desenvolvimento e do README |
| 4361 | PostgreSQL da corrida (`tools/pg/race.php`) |
| 4362 | aplicação do teste de navegador (padrão de `E2E_PORT`): T1, T2 e T8 |
| 4363, 4364, 4365, 4366 | `E2E_PORT` das tarefas paralelas: 4363 na T4, 4364 na T5, 4365 na T6, 4366 na T7 |
| 4367 | `site/` servido por `php -S` para o teste e os prints da página |
| 4368 | clone limpo do QA (T9) |
| 4369 | aplicação da gravação de vídeo |

O servidor de desenvolvimento e o do teste sobem com `PHP_CLI_SERVER_WORKERS=4` e `--no-reload`, para que duas telas consultando não esperem uma pela outra. SQLite em WAL, `busy_timeout` 5000 e `transaction_mode` `IMMEDIATE` em `config/database.php`. Bancos de teste, para duas tarefas rodarem na mesma pasta sem uma apagar as tabelas da outra: `composer check` usa `:memory:` (fixo no `.env.testing`) e não escreve na árvore (`pint --test`); o teste de navegador usa `storage/framework/testing/e2e-<E2E_PORT>.sqlite`; a corrida usa `storage/framework/testing/race.sqlite` ou o PostgreSQL da 4361. Ficam em `storage/framework/testing/`, fora do Git, porque `/private/tmp` não existe no Linux do CI.

Em produção: PostgreSQL 18 é o recomendado. Em MySQL 8.4 as migrações, as restrições e a corrida passam no CI, com o nível de isolamento `READ COMMITTED`; a suíte inteira nunca rodou lá. HTTPS, `php artisan schedule:work` ou cron para a conciliação. Não precisa de fila.

- **Proxies confiáveis**: atrás de proxy ou balanceador HTTPS, definir `TRUSTED_PROXIES` (lido em `bootstrap/app.php`, com `trustProxies`). Sem isso, todo cliente chega com o endereço do proxy, e o limite de erros do código vira um limite da casa inteira.
- **Provedor**: a v1 só tem o simulado. Com `APP_ENV=production` ela só sobe com `SEATPAY_DEMO=true`, e nesse modo nenhum dinheiro é recebido de verdade.

## Direção visual

**A identidade nasceu de uma ficha de design**, escrita por outro time antes do código, com os tokens claro e escuro, as medidas, os componentes com estados, o movimento e a forma da página. Ela não está no repositório. O que vale é o que ficou no código: cores, fontes e movimento em `resources/css/tokens.css`; comanda, canhoto, carimbo e rasgo em `resources/css/tab.css`; e os componentes em `resources/views/components`, que `/design-system` mostra em ambiente local.

Não há tabela de tokens aqui, para não haver duas fontes: cor, fonte, medida e curva de movimento se leem nesses arquivos. Em resumo: comandas de papel claro sobre parede vermelha, título em Alfa Slab One, texto em Courier Prime, situação em carimbo e o pé que se rasga em canhotos.

O que a ficha fixa e que a primeira versão deste plano fazia diferente:

- Não existe "bloco de comanda" com três vias coloridas, nem trilho de aço escuro. O papel é um só, o da ficha, em todas as áreas.
- O cliente tem uma comanda só, na largura do celular, sem menu e sem tabela. Não há telas separadas de cardápio, conta e pagamento.
- Cada item traz a inicial de quem pediu. O pé da comanda traz o canhoto de cada pessoa, e pagar é o botão do canhoto. Dividir é o pé se rasgar em canhotos.
- O trilho de comandas é só da cozinha. Ele não aparece na primeira dobra da página.
- Salão em grade de mesas. Tabela só no caixa. Gerência em páginas.
- Há tema claro e escuro.
- Cada pessoa cai direto na tela do seu posto; só a gerência troca de posto.

### O que a ficha não cobre

São acréscimos deste plano, feitos só com os componentes, as cores, as fontes, as medidas e o movimento da ficha. A T2 confirmou cada um na tela e anotou em `docs/decisions/T2.md`.

- **Entrada**: o código e o apelido são dois campos no alto da comanda, antes dos itens. Sem comanda aberta, no lugar deles vem o aviso para chamar o garçom.
- **Cardápio**: um trecho da própria comanda, abaixo dos itens pedidos, num `<details>` nativo ("pedir"): aberto enquanto a comanda está vazia, fechado depois do primeiro pedido. Cada linha do cardápio tem a forma do item da ficha; as opções abrem na própria linha; o que foi escolhido entra na comanda como linha "a enviar", com o botão de enviar. Sem JavaScript o cardápio continua legível.
- **Marca de quem pediu**: a inicial. Com duas pessoas de mesma inicial, o menor começo do apelido que não se repete. Unidade sem dono não tem marca e entra no canhoto "mesa".
- **Canhoto da mesa e "pagar também o resto da mesa"**: o canhoto "mesa" soma as unidades sem dono. No próprio canhoto de quem paga há a opção de levar junto o resto da mesa.
- **Dividir por igual**: o pé se rasga em N canhotos iguais, de 2 a 20. Quando não cabem lado a lado, os canhotos quebram em linhas; o pé nunca rola de lado.
- **Pix no canhoto**: o canhoto "pagando" cresce e mostra o QR, o copia e cola, a contagem do vencimento, cancelar e a faixa "pagamento simulado".
- **Situação sem cor nova**: a ficha não tem cor de sucesso, de aviso nem de erro. Situação é carimbo de palavra. Erro, atraso, bloqueio e esgotado usam palavra, ícone e as cores `texto` e `destaque`.
- **Cozinha**: o trilho rola de lado dentro da área dele, com nome acessível e teclado, sem a página rolar junto; em 320 e 375 px mostra uma comanda por vez. "Começar" e "Pronto" ficam na comanda que desceu do trilho. O atraso é o tempo escrito ("+12 min"). Os esgotados abrem por um botão no canto, porque a tela não tem navegação.
- **Salão**: cada mesa da grade traz o nome e o resumo da comanda (livre, aberta, com item pronto, pagando), escritos. Tocar numa mesa abre a comanda dela no lugar da grade, com voltar.
- **Caixa**: a tabela de contas abertas. Abaixo de 768 px cada linha vira um bloco, sem rolar de lado. O detalhe é a comanda da conta: ao lado da tabela de 1024 px para cima, no lugar dela abaixo disso. O fechamento do dia é uma comanda comprida, a fita.
- **Gerência**: a ficha dá duas páginas, Cardápio e Relatórios. Mesas com a folha de QR, estações e equipe não cabem em nenhuma das duas: entram numa terceira página, Casa. Relatórios mostra os fechamentos como fitas, sem tabela. A troca de posto é uma lista curta no canto.
- **Login e simulador de Pix**: uma comanda com os campos, e a faixa "pagamento simulado" no simulador.
- **Comanda no computador**: a comanda do cliente e as comandas de detalhe usam a largura de comanda da ficha, centradas; em 320 px ocupam a largura toda.
- **Ícones**: só Lucide, copiados de `lucide-static` como componentes Blade.
- **Folha de QR**: impressa em A4, sempre no claro, uma etiqueta por mesa com o QR e o endereço escrito embaixo, como a ficha pede para o QR.
- **A página (`site/`)**: forma, navegação, ordem das seções e fechamento são os da ficha, descritos no critério 37 de `docs/objetivo.md`. A comanda da dobra é HTML vivo com o CSS do produto (decisão 24); o rasgo roda uma vez, numa área própria, com pausar e repetir, e para quando a pessoa interage. Dentro da ordem da ficha: os prints do celular entram em "pedir pelo QR", o vídeo em "dividir a conta", o print do trilho em "a cozinha e o trilho dela", o da grade em "o salão", o da tabela em "o caixa", e o comando de instalar com o link para os limites conhecidos em "instalar", sem bloco de terminal solto.
- **`/design-system`**: página só local, pedida pela skill `front-end-design-system`, com os componentes da ficha em todos os estados. Não é tela do produto e fica fora da matriz.
