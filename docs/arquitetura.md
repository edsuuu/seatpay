# tapcheck: arquitetura

## Stack

Versões conferidas em 23/12/2026 no Packagist e no npm, travadas sem `^` nem `*`.

| Peça | Versão | Para quê |
|---|---|---|
| PHP | 8.4 | exigido pelo Pest 5 |
| Laravel | 13.49.0 | aplicação |
| Livewire | 4.4.13 | todas as telas, em classe com view separada |
| `bacon/bacon-qr-code` | 3.1.1 | QR da mesa e do Pix simulado, em SVG |
| Tailwind e Vite | 4.3.5 e 8.4.5 (`@tailwindcss/vite` 4.3.5, `laravel-vite-plugin` 3.2.2) | CSS com os tokens em `@theme` |
| SQLite | 3.54 | desenvolvimento e testes locais |
| PostgreSQL | 18.7 | corrida local (`embedded-postgres` 18.7.0-beta.19, só em `tools/pg/`) e CI |
| MySQL | 8.4 | só no CI, que não roda neste programa (sem push): ainda não testado |
| Pest, Larastan, Pint | 5.5.0, 3.16.0, 1.33.0 | teste, análise e estilo |
| Playwright | 1.66.1 | teste de navegador, prints e vídeo, com `channel: 'chrome'` (não baixa navegador) |
| `@fontsource/alfa-slab-one`, `@fontsource/courier-prime` | 5.3.1 | origem dos WOFF2 (OFL-1.1), copiados para `public/fonts/` |

Fica de fora: Fortify (só a equipe entra, e é uma tela), Reverb, Redis, fila, pacote de permissão, Filament e SDK de provedor. O motivo de cada um está em "Decisões".

## Módulos

```
app/Domain/      PHP puro, sem Laravel
  Money                 formata centavos; nenhum float
  EqualSplit            parts(valor, n): partes inteiras, as primeiras levam o centavo que sobra;
                        recusa valor menor que n, então nunca devolve parte zero
  OptionSelection       confere grupos (mínimo, máximo, dono) e devolve o preço da unidade
  TablePin              gera e compara o código de 4 dígitos
  BillSummary           total, pago, em andamento (pagamento ou estorno em curso) e falta, a partir das linhas
  ItemStatusEnum, PaymentStatusEnum, PaymentMethodEnum, StaffRoleEnum, com as transições permitidas
app/Services/    Regra com transação e Eloquent
  Tables/SessionLock            única porta para mudar dinheiro: trava a comanda, roda o trabalho e,
                                no fim, confere "zerou, fecha" (closeIfSettled)
  Tables/TableSessionService    abrir, entrar com código, gerar outro código, remover aparelho, fechar
  Orders/OrderService           fazer pedido (do carrinho do aparelho ou das linhas do garçom), cancelar item
  Cart/CartService              carrinho do aparelho, na tabela cart_lines: pôr, mudar, tirar, ler
  Kitchen/KitchenService        começar, pronto e esgotado (sempre com a estação de quem age), entregue
  Bill/BillService              ler a conta (resumo e o que dá para pagar), dividir por igual, desfazer
  Payments/PaymentService       iniciar, aplicar o estado do provedor, cancelar (quem iniciou ou o caixa),
                                estornar em duas etapas, estornar aprovação tardia, conciliar
  Closing/DayClosingService     fechar o dia e montar o relatório
  Menu/MenuService              cardápio pronto para a tela do cliente e do garçom
  Manage/                       só o que tiver regra (trocar o QR, desativar pessoa); o resto da gerência é CRUD direto
app/Gateways/Payments/   Fronteira externa
  PaymentGatewayInterface       createPixCharge, findCharge, findChargeByReference, cancelCharge,
                                refundCharge, parseWebhook. createPixCharge e refundCharge são idempotentes
                                pela referência: repetir devolve a mesma cobrança e o mesmo estorno
  FakeGateway                   o provedor simulado, com a tabela fake_charges só dele
  ChargeData, WebhookEventData  o que entra e sai da fronteira
app/Livewire/    Telas finas, que só chamam Services
  Guest/      Entry, Menu, Tab (comanda), Bill (conta e divisão), Pay, Receipt
  Station/    Board (trilho de tíquetes), SoldOut
  Floor/      Tables, TableDetail, OrderEntry
  Cashier/    Sessions, SessionDetail, DayClosing, ClosingReport
  Manage/     Menu, Tables, Stations, Staff
  Auth/Login, Simulator/Pix
app/Http/        WebhookController, ClosingExportController; middlewares: cabeçalhos de segurança
                 (CSP com nonce), aparelho na comanda (EnsureGuestAtTable, pelo cookie do aparelho),
                 papel da equipe
app/Providers/   liga a interface de pagamento ao provedor do config e recusa o simulado em produção
app/Console/     tapcheck:criar-gerente, tapcheck:demo, tapcheck:conciliar (a cada minuto)
tools/pg/        PostgreSQL local para a corrida (pacote npm à parte, fora do npm ci do projeto)
tools/midia/     prints e vídeo do produto
site/            página estática, sem build
```

Regra de dependência: `Domain` não importa nada de fora. `Services` usa `Domain`, modelos e a interface do provedor. `Livewire` e `Http` só chamam `Services`, com uma exceção: o cadastro simples da gerência (`Livewire/Manage/**`: criar, editar e arquivar mesa, categoria, item, opção, estação e pessoa) valida no componente e usa o modelo direto, porque um serviço ali seria camada sem uso. O que tiver regra vai para `Services/Manage/`. A interface de pagamento existe por pedido do dono ("mesma interface de um provedor real") e é a única do projeto.

## Dados

Dinheiro é sempre `integer` com sinal, em coluna terminada em `_cents`.

| Tabela | O que guarda | Garantia no banco |
|---|---|---|
| `users` | equipe: nome, e-mail, senha, `role` (gerente, garçom, caixa, estação), `station_id` quando o papel é estação, `is_active` | e-mail único |
| `stations` | Cozinha, Bar | `slug` único |
| `menu_categories` | nome, ordem, estação padrão | |
| `menu_items` | categoria, estação (ou a da categoria), nome, descrição, `price_cents`, `is_available` (falso = esgotado), `is_active` | `CHECK price_cents > 0` |
| `option_groups`, `options` | grupo por item com `min_select` e `max_select`; opção com `price_delta_cents` | `CHECK price_delta_cents >= 0` |
| `dining_tables` | nome ("Mesa 12"), `qr_token` aleatório de 32 caracteres, `is_active` | `qr_token` único |
| `table_sessions` | a comanda: mesa, `status` (`open`, `closed`), `pin`, `failed_pin_attempts`, `bill_version`, quem abriu e fechou, `total_cents` e `paid_cents` gravados ao fechar, `day_closing_id` | `open_table_id` único: igual à mesa enquanto aberta, nulo depois. É o que impede duas comandas abertas na mesma mesa nos três bancos |
| `guests` | aparelho na comanda: apelido, `token_hash` (SHA-256 do segredo que fica no cookie do aparelho), `revoked_at` | `token_hash` único |
| `cart_lines` | carrinho do aparelho antes do envio: aparelho, item, opções escolhidas (JSON de ids), observação, quantidade | `CHECK quantity > 0` |
| `orders` | um envio: comanda, aparelho ou garçom, `client_token`, `request_hash` (SHA-256 das linhas enviadas) | `client_token` único |
| `order_items` | **uma linha por unidade**: pedido, comanda, item, estação, `line` (linha dentro do pedido), nome e opções copiados, observação, `price_cents`, `status`, quem cancelou e por quê, `bill_split_id`, `payment_id` | `CHECK price_cents > 0`; `CHECK` de que `bill_split_id` e `payment_id` não vêm juntos; as duas chaves estrangeiras sem `ON DELETE SET NULL` nem `CASCADE` |
| `bill_splits` | divisão por igual: comanda, número de partes, valor dividido | |
| `bill_shares` | parte da divisão: valor, `payment_id` | `CHECK amount_cents > 0`; parte que chegaria a zero é apagada, nunca gravada |
| `payments` | comanda, aparelho ou caixa, meio (pix, dinheiro, maquininha), `amount_cents`, `status`, `client_token`, `request_hash` (SHA-256 do que foi pedido para pagar), `reference`, `provider_charge_id`, `expires_at`, quem cancelou, quem estornou e por quê, `late_approved_at` (aprovação que chegou depois de encerrado), `refunded_at` | `client_token` e `reference` únicos; `CHECK amount_cents > 0` |
| `payment_events` | avisos recebidos, com `processed_at` nulo até aplicar | único `(provider, event_key)` |
| `fake_charges` | cobranças do provedor simulado; o `id` é um texto aleatório de 32 caracteres, que vira o `provider_charge_id` e o endereço do simulador | `reference` único |
| `day_closings` | quem e quando, comandas, itens vendidos e cancelados, bruto, por meio, estornado | |

`CHECK`: o construtor de esquema do Laravel não tem. Em PostgreSQL e MySQL entra com `ALTER TABLE ... ADD CONSTRAINT`; no SQLite, que não aceita isso depois de criada a tabela, entra como gatilho `BEFORE INSERT/UPDATE` com `RAISE(ABORT)`. Um teste tenta violar cada regra. O MySQL recusa `CHECK` sobre coluna usada em ação referencial de chave estrangeira, então `bill_split_id` e `payment_id` (em `order_items` e em `bill_shares`) têm chave estrangeira sem `ON DELETE SET NULL` e sem `CASCADE`: quem solta a unidade ou a parte é o código, com `UPDATE` explícito dentro da trava.

Não há coluna de saldo na comanda aberta. Total, pago e falta saem sempre das linhas (`BillService`), então não existe contador para sair de sincronia. `total_cents` e `paid_cents` só são gravados uma vez, ao fechar, para o relatório.

**Nada que importa mora na sessão do Laravel** (decisão 16). O `Store::save()` do Laravel 13.49.0 regrava a sessão inteira no fim de toda requisição, sem conferir se mudou; com telas em consulta periódica, uma requisição que começou antes e terminou depois desfaz o que a outra gravou.

- **Aparelho**: ao entrar com o código, o servidor gera um segredo aleatório, grava o SHA-256 em `guests.token_hash` e manda o segredo num cookie próprio (`tapcheck_guest`: cifrado pelo Laravel, `HttpOnly`, `SameSite=Lax`, `Secure` em produção). O cookie é escrito uma vez, só na resposta da entrada; nenhuma outra requisição o regrava.
- **Carrinho do aparelho**: tabela `cart_lines`. Cada "adicionar" é um `INSERT` e cada mudança é um `UPDATE` de uma linha, então duas abas não se atropelam. O envio lê e apaga o carrinho na mesma transação que cria o pedido.
- **Carrinho do garçom**: estado do componente `Floor/OrderEntry`, numa tela só; as linhas vão na requisição.
- **`client_token`**: propriedade travada (`#[Locked]`) do componente que envia (carrinho ou pagamento), gerada ao montar a tela e trocada depois de cada envio concluído. Toque duplo e reenvio depois de resposta perdida levam o mesmo token; outra aba tem o seu.
- A sessão do Laravel fica só com o que o framework põe: o CSRF e o login da equipe. Um teste de arquitetura falha se `app/Livewire/Guest` ou `app/Services` escrever na sessão.

## O modelo da conta

Cada centavo da comanda pertence, a todo momento, a exatamente uma coisa que pode ser paga:

- uma **unidade livre** (`order_items` sem divisão e sem pagamento), ou
- uma **parte** de uma divisão por igual (`bill_shares`).

Um pagamento é um conjunto dessas coisas, e o valor dele é a soma delas. Não existe pagamento "de um valor solto".

- **Por item**: reivindica as unidades marcadas.
- **Por igual**: `BillService` pega as unidades livres daquele momento, marca todas com a divisão e cria N partes com `EqualSplit::parts`. Cada pessoa reivindica uma parte. Item pedido depois fica como unidade livre, fora da divisão, e a tela diz isso.
- **Tudo que falta**: reivindica todas as unidades livres e todas as partes sem dono.

Estados do pagamento: `pending`, `approved` e `refunding` são **vivos**: seguram as unidades e partes que reivindicaram. Os encerrados são `declined`, `expired`, `canceled` e `refunded`. No código e no banco os valores ficam em inglês; na tela, em português. Quando um pagamento encerra, tudo o que ele reivindicava volta a ficar livre.

`refunding` é o estorno em curso (decisão 17): o caixa pediu, o provedor ainda não confirmou. Na conta, o que ele segura aparece como "em andamento", junto com o que está em pagamento. A exceção é o `refunding` de aprovação tardia (`late_approved_at` preenchido): o pagamento já tinha encerrado e soltado tudo, então ele não segura nada e só registra o dinheiro que precisa voltar.

Valores zero não existem no modelo:

- item e unidade têm preço maior que zero (`CHECK`); item de R$ 0,00 fica para a versão com cortesia;
- dividir por igual é recusado quando o valor é menor que N centavos;
- cancelar item dentro de uma divisão: o preço dele sai das partes em aberto, que são redivididas entre si; se sobrar menos centavos que partes em aberto, ficam tantas partes quantos centavos; parte que chegaria a zero é apagada; se o preço for maior que a soma das partes em aberto, o cancelamento é recusado; divisão que fica sem nenhum item é desfeita.

A comanda fecha quando não há unidade livre, nem parte sem dono, nem unidade ou parte presa a pagamento `pending` ou `refunding`, e existe pelo menos um pagamento `approved`. Essa conferência (`closeIfSettled`) mora num ponto só: a `SessionLock` a executa no fim de todo trabalho feito em comanda aberta. Assim a comanda fecha tanto quando o último pagamento é aprovado quanto quando o garçom cancela o último item que faltava pagar. Comanda sem nenhum pagamento aprovado (vazia, ou com tudo cancelado) é fechada à mão. Como o fechamento olha as linhas dentro da trava, item novo nunca fica de fora: ou entrou antes e impede o fechamento, ou chega depois e é recusado com "a comanda fechou".

## Fluxo

```
garçom abre a mesa → TableSessionService.open → comanda aberta, código de 4 dígitos
cliente lê o QR → /m/{qr_token} → cardápio (público)
  → código + apelido → TableSessionService.join → guest criado, cookie do aparelho
  → carrinho (cart_lines) → "Enviar pedido" → OrderService.place, dentro da SessionLock:
       1. client_token já usado: carrinho vazio (já consumido) ou mesmo request_hash
          → devolve o pedido que existe; conteúdo diferente → recusa com aviso e
          a tela recebe token novo. Nunca devolve pedido antigo como sucesso de conteúdo novo
       2. lê o carrinho dentro da trava e confere cada linha no banco: item ativo e
          não esgotado, opções, quantidade
       3. qualquer problema → não cria nada e diz qual
       4. grava o pedido e uma order_items por unidade, com o preço calculado no servidor,
          e apaga as linhas do carrinho que leu, na mesma transação
estação (consulta a cada 3 s) → tíquete por pedido e estação → Começar → Pronto
garçom → "Para levar" → Entregue
cliente (consulta a cada 4 s) → comanda com a situação de cada item → conta
  → escolhe: tudo, itens ou parte → PaymentService.start, dentro da SessionLock:
       1. client_token já usado: mesmo request_hash → devolve o pagamento que existe;
          diferente → recusa com aviso
       2. recalcula o valor pelas linhas; diferente do que a tela mostrou → "a conta mudou"
       3. grava o pagamento pendente e reivindica cada coisa com UPDATE condicional
  → fora da trava: FakeGateway.createPixCharge(reference, valor, vencimento)
  → tela do Pix (QR e copia e cola do simulado), consultando a cada 2 s
  → aviso assinado → WebhookController → payment_events → PaymentService.sync:
       lê o estado no provedor e aplica dentro da SessionLock
         aprovado: pending → approved; closeIfSettled: nada mais a pagar → comanda fecha, mesa livre
         recusado, vencido, cancelado: encerra e solta o que reivindicava
         aprovado com o pagamento já encerrado: estorno automático (decisão 17)
  → recibo com o carimbo PAGO
caixa → comandas abertas → recebe em dinheiro ou maquininha (PaymentService.start já aprovado),
        estorna (approved → refunding → refunded), cancela Pix pendente de cliente,
        cancela item, fecha comanda sem saldo
caixa → fechamento do dia → DayClosingService.close → relatório e CSV
```

Situação da unidade: `received → preparing → ready → delivered`, e `canceled` a partir de qualquer uma enquanto a unidade não estiver em pagamento nem paga. Cada mudança é `UPDATE ... WHERE status = <de>`; zero linhas afetadas quer dizer que outra tela já mudou. "Começar" e "Pronto" levam também `AND station_id = <estação de quem age>`, e "esgotado" confere a estação do item (a dele ou a da categoria): o Bar não muda nada da Cozinha, nem mandando o identificador direto.

## Decisões

**1. Trava da comanda: `UPDATE` na linha da sessão como primeira instrução da transação.**
`SessionLock::run($sessionId, $work)` abre a transação, roda `UPDATE table_sessions SET bill_version = bill_version + 1 WHERE id = ? AND status = 'open'` e só então executa o trabalho. No PostgreSQL e no MySQL a linha fica travada até o commit; no SQLite a transação é `IMMEDIATE` e trava a escrita do banco. Zero linhas: a comanda fechou. Pedido, cancelamento, divisão, início e resultado de pagamento, estorno e fechamento passam por ela, e nenhuma chama a rede lá dentro. No fim do trabalho, ainda dentro da transação, ela roda `closeIfSettled`. Existe uma segunda entrada, `SessionLock::runEvenIfClosed`, com o mesmo `UPDATE` sem o filtro de `status`: trava a linha da comanda aberta ou fechada, não roda `closeIfSettled` e só é usada pelo estorno da aprovação tardia, que não mexe em item nem reabre a comanda.
Alternativas: `lockForUpdate()` (no SQLite não trava nada, e o teste local passaria sem provar); só `UPDATE` condicional em contadores de saldo (funciona para um número, mas a divisão e o fechamento precisam ler várias linhas de forma consistente); isolamento serializável (exige repetir a transação e muda por banco); trava no Redis (mais um serviço, e a trava pode vencer no meio).
Motivo: uma regra só, igual nos três bancos. A reivindicação continua condicional (`WHERE payment_id IS NULL`, conferindo as linhas afetadas), como segunda barreira para quem esquecer a trava. Provado em `docs/prototipo/`: 40 processos em SQLite e PostgreSQL 18.7, e a versão ingênua cobrou a mesma conta até 40 vezes.

**2. Uma linha por unidade.**
Três chopes viram três `order_items`. Alternativa: linha com quantidade mais uma tabela de unidades (mais uma tabela e duas fontes para o total) ou quantidade paga parcial (reintroduz conta de saldo). Motivo: pagar por item vira reivindicar linhas inteiras, e a soma é exata. A estação agrupa por `line` para mostrar "3× Chope". `ponytail:` até 20 unidades por linha e 50 por pedido; se um dia a casa vender em volume, a saída é a tabela de unidades.

**3. Divisão por igual é uma foto das unidades livres, não um valor.**
Alternativa: pagamento de valor solto sobre o saldo. Rejeitada: depois de alguém pagar "um terço", as unidades continuariam parecendo não pagas para quem divide por item, e as duas formas se atropelariam. Com a foto, por item e por igual convivem (quem sai mais cedo paga os seus; o resto divide o que sobrou) e todo pagamento sabe o que cobre. Custo aceito: item pedido depois da divisão fica fora dela e é pago à parte ou numa nova divisão.

**4. Aviso do provedor é gatilho, não verdade.**
O aviso só diz "olhe a cobrança X". `PaymentService::sync` lê o estado no provedor e aplica. Alternativa: confiar no corpo do aviso (quebra com aviso fora de ordem). Motivo: a ordem de chegada deixa de importar, e o mesmo código serve ao aviso, à tela que consulta e à conciliação. `payment_events` guarda o aviso com `processed_at` nulo e só marca depois de aplicar: repetido já aplicado responde 200; falha na consulta responde 5xx para o provedor reenviar. Quem impede a aplicação dupla é o `UPDATE ... WHERE status = 'pending'`.

**5. Sem cobrança dupla em cinco pontos.**
(a) `client_token` único no pagamento, nascido no componente da tela de pagar (propriedade travada): toque duplo e reenvio devolvem o mesmo pagamento; outra aba tem outro token e para na reivindicação condicional, e a tela mostra o pagamento em andamento do aparelho. Token repetido pedindo outra coisa (`request_hash` diferente) é recusado. (b) Reivindicação condicional dentro da trava: dois aparelhos nunca levam a mesma unidade ou parte. (c) `reference` (`tapcheck-<id>`) vai ao provedor como chave de idempotência: repetir a criação devolve a mesma cobrança, e a cobrança cuja resposta se perdeu é achada por `findChargeByReference`. (d) Pagamento só é solto depois que o provedor confirma um estado final (recusado, vencido, cancelado); vencido aqui, primeiro cancela lá. Provedor fora do ar: continua pendente. (e) Aprovação que chega para pagamento já encerrado, o que só acontece se o provedor quebrar o contrato, é estornada sozinha e registrada, com a comanda aberta ou fechada (decisão 17).

**6. A mesa só pede com comanda aberta pelo salão e código de 4 dígitos.**
O QR impresso é fixo e só identifica a mesa. Alternativas: QR novo a cada comanda (exige imprimir ou o garçom mostrar a tela a cada mesa); aprovação do garçom para cada aparelho (atrito a cada pessoa que chega); só o QR (quem fotografou pede de casa). Motivo: o código muda a cada comanda, cabe na cabeça e aparece na tela de quem já entrou, para os amigos entrarem. Contra força bruta: 8 erros seguidos bloqueiam a entrada daquela comanda até o garçom gerar outro código (contador com `UPDATE ... SET failed_pin_attempts = failed_pin_attempts + 1`), e 5 **erros** por minuto por comanda e endereço recebem 429 até o minuto virar. Só o erro conta: código certo não consome o limite, porque a mesa inteira sai pelo mesmo endereço do Wi-Fi da casa. A primeira versão contava tentativas por endereço e barraria o sexto amigo a entrar no mesmo minuto. O código fica em texto no banco porque o garçom precisa vê-lo e ele morre com a comanda. O garçom remove aparelho; o gerente troca o `qr_token`.

**7. A comanda fecha sozinha quando zera.**
Alternativa: ficar "quitada" até o garçom fechar. Motivo: o código morre junto com a conta e a mesa libera sem depender de ninguém. Quem quiser pedir mais chama o garçom, que abre outra. Itens ainda não entregues continuam na estação e em "Para levar". A conferência é uma só (`closeIfSettled`, na `SessionLock`) e vale para qualquer caminho que zere a conta: aprovação do último pagamento ou cancelamento do último item em aberto. Comanda sem nenhum pagamento aprovado é fechada à mão.

**8. Tempo real por consulta periódica (`wire:poll`).**
Alternativa: Reverb com WebSocket (mais um processo para subir, vigiar e proteger). Motivo: uma casa tem dezenas de telas, não milhares, e 2 a 5 s de atraso servem para comanda. `ponytail:` teto na casa de algumas centenas de aparelhos consultando ao mesmo tempo; a saída é trocar a consulta por eventos do Reverb, sem mexer nos serviços.

**9. Só Pix no celular; dinheiro e maquininha no caixa.**
Alternativa: cartão no celular. Exige o SDK de um provedor para o número do cartão nunca passar pelo servidor, e a v1 só tem o simulado. Motivo: nenhum dado de cartão existe no sistema.

**10. Provedor simulado com o contrato de um real.**
`FakeGateway` guarda as cobranças em `fake_charges`, que nenhuma outra classe lê. A tela `/simulador/pix/{cobrança}` faz o papel do banco do cliente: pagar, recusar, deixar vencer. O `{cobrança}` é o identificador aleatório de 32 caracteres, não um número em sequência, para ninguém aprovar a cobrança dos outros trocando o endereço. Com `APP_ENV=production` e o provedor `fake`, a aplicação lança erro ao subir ("provedor simulado em produção; configure um provedor real ou defina TAPCHECK_DEMO=true"), a não ser que `TAPCHECK_DEMO=true` esteja no ambiente; um teste cobre os dois casos. O aviso sai assinado (`X-Signature: t=<segundos>,v1=<HMAC-SHA256 de "t.corpo">`, tolerância de 5 minutos) e é entregue por dentro da aplicação, passando pela rota de verdade. `ponytail:` entrega por dentro porque o servidor embutido do PHP pode ter um processo só; um provedor real chama pela rede. O simulado tem três modos de teste: "cobra e derruba a resposta", "aprova depois de cancelado" e "fora do ar no estorno".

**11. Entrada da equipe sem Fortify.**
Uma tela com `Auth::attempt`, limite de tentativas e papel em `users.role`. Não há cadastro aberto nem recuperação por e-mail: o gerente cria a pessoa e redefine a senha. Alternativa: Fortify (traz cadastro, recuperação e dois fatores que a v1 não usa).

**12. Cardápio sem foto.**
A identidade é a comanda de papel: o cardápio é tipográfico. Alternativa: envio de imagem (validação, armazenamento e 24 fotos de exemplo que não podem ser quadrado cinza). Fica para depois.

**13. Fechamento do dia só com tudo fechado.**
`DayClosingService::close` recusa com comanda aberta, pagamento `pending` ou pagamento `refunding` (inclusive o de aprovação tardia em comanda já fechada) e lista quais. Alternativa: fechar o que já fechou e deixar o resto para o dia seguinte (o faturamento de uma noite se dividiria em dois relatórios). Dois caixas ao mesmo tempo: o fechamento marca as comandas com `UPDATE ... WHERE day_closing_id IS NULL`; quem não marcou nenhuma desfaz e avisa que já foi fechado.

**14. CSP com nonce e Livewire em `csp_safe`, desde a primeira tarefa.**
Apelido e observação são texto do cliente que aparece na tela da equipe. O Blade escapa; a CSP é a segunda barreira. O modo padrão do Livewire exige `unsafe-eval`; o `csp_safe` existe na 4.4.13 e já roda em outro projeto desta máquina. O teste de navegador falha com qualquer violação no console.

**15. Projeto único por casa.**
Sem multi-inquilino. Uma instalação, um restaurante.

**16. Carrinho, token e aparelho fora da sessão do Laravel.**
O plano anterior guardava carrinho, `client_token` e `guest_id` na sessão. Conferido no framework instalado (13.49.0, `Illuminate\Session\Store::save`): a sessão inteira é regravada no fim de cada requisição. A consulta de 4 s começa, "Enviar" grava carrinho vazio e token novo, a consulta termina e devolve o carrinho antigo e o token antigo; a pessoa acrescenta uma cerveja, envia, o servidor vê o token antigo e devolve o pedido antigo como sucesso. A cerveja nunca chega ao bar. A mesma corrida apagaria o `guest_id` logo depois da entrada.
Escolhido: aparelho em cookie próprio, carrinho em `cart_lines`, token no componente e `request_hash` no pedido e no pagamento (ver "Dados"). Alternativa: bloqueio de sessão do Laravel (`->block()`) na rota de atualização do Livewire. Rejeitada: põe em fila todas as requisições do aparelho, inclusive a consulta de 2 s da tela do Pix; depende de um cache com trava atômica; não cobre as rotas `GET`; e deixa o defeito a um esquecimento de distância. Com o estado fora da sessão, não há o que perder.

**17. Estorno em duas etapas, com o estado `refunding`.**
Estornar é devolver dinheiro no provedor (rede, fora da trava) e soltar itens aqui (dentro da trava). Sem estado intermediário, as duas ordens quebram: devolver antes e a comanda fechar no meio deixa o pagamento "aprovado" com o dinheiro devolvido; marcar antes e o provedor cair cobra os itens de novo sem ter devolvido.
- **Estorno pelo caixa** (Pix aprovado, comanda aberta): dentro da `SessionLock`, `UPDATE payments SET status = 'refunding' ... WHERE id = ? AND status = 'approved'` (zero linhas: outro caixa já pediu). O pagamento continua segurando o que cobria, então a comanda não fecha, nem sozinha nem à mão, e o dia não fecha. Fora da trava, `refundCharge(reference)`, idempotente. Confirmado, de novo dentro da trava: `refunding → refunded` e solta os itens. Falhou: fica `refunding`; `tapcheck:conciliar` repete a cada minuto e o caixa tem "conferir agora".
- **Dinheiro e maquininha**: não há provedor. `approved → refunded` e a soltura acontecem na mesma trava; quem devolve o dinheiro é o caixa.
- **Aprovação tardia** (o provedor aprova um pagamento `declined`, `expired` ou `canceled`): o pagamento já soltou tudo e a comanda pode ter fechado. Dentro de `SessionLock::runEvenIfClosed`: `status = 'refunding'`, `late_approved_at = agora`, sem reivindicar nada. Fora da trava, `refundCharge`. Confirmado: `refunded`. Falhou: a conciliação repete. Como o pagamento nunca volta a `approved`, o pago não passa do total em nenhum momento.
Alternativa: estornar só com a comanda aberta e deixar a aprovação tardia para o caixa resolver à mão. Rejeitada: é dinheiro de cliente parado na conta da casa sem registro.

## Segurança

- **Fronteira do cliente**: toda ação confere, no servidor, que o aparelho do cookie `tapcheck_guest` (comparado pelo SHA-256 em `guests.token_hash`) pertence a uma comanda aberta e não foi removido. Identificadores vindos da tela (unidade, parte, pagamento) são conferidos contra a comanda do aparelho. Propriedade pública do Livewire é tratada como entrada.
- **Preço e valor** saem do banco. O navegador manda só identificadores, quantidades e o valor que viu, usado apenas para avisar que a conta mudou.
- **Código da mesa**: `random_int`, comparação com `hash_equals`, bloqueio por comanda e limite de erros por comanda e endereço (decisão 6). O endereço só é o do cliente se os proxies confiáveis estiverem configurados (ver "Portas e ambiente").
- **Equipe**: rotas com `auth` e `can:` por papel, fechadas por padrão. Um teste percorre a matriz inteira. Papel não basta na estação: o `KitchenService` recebe a estação de quem age e a põe no `WHERE`.
- **Aviso de pagamento**: HMAC com segredo em `.env`, carimbo de tempo com tolerância, evento único. Rota fora do CSRF e com limite de requisições.
- **Entrada de texto**: apelido até 20 caracteres, observação até 140, validados e escapados.
- **Cabeçalhos**: CSP com nonce, `X-Content-Type-Options`, `Referrer-Policy`, `frame-ancestors 'none'`. Cookie de sessão `HttpOnly`, `SameSite=Lax` e `Secure` em produção.
- **Simulador**: a tela só existe com o provedor `fake`, com identificador aleatório no endereço, e a faixa "pagamento simulado" não pode ser desligada nesse modo. Em produção o provedor `fake` só sobe com `TAPCHECK_DEMO=true` (decisão 10).
- **CSV do fechamento**: todo texto vindo de pessoa (apelido, motivo, nome) que comece por `=`, `+`, `-`, `@`, tabulação ou retorno de carro sai com apóstrofo na frente. Valores em centavos saem como número.
- **Dados pessoais**: só o apelido. Nenhum CPF, telefone ou e-mail de cliente.
- **Registro**: canais `pagamentos` e `salao`, mensagem fixa com nível, exceção no contexto, segredo e assinatura mascarados. O histórico de dinheiro é a própria tabela `payments`; cancelamento e estorno guardam quem fez e o motivo.

## Falhas

| Falha | O que acontece |
|---|---|
| Banco ocupado (SQLite) | `busy_timeout` de 5 s; estourou, a ação é desfeita, registrada, e a tela pede para tentar de novo |
| Provedor fora do ar ao criar a cobrança | o pagamento fica pendente; a conciliação procura pela referência; depois de 60 s sem achar, cancela e solta |
| Aviso perdido | a tela do Pix consulta a cada 2 s; `tapcheck:conciliar` relê os pendentes e repete os estornos em curso a cada minuto; abrir a conta relê até 3 pendentes vencidos, então não depende do agendador |
| Provedor fora do ar ao vencer | nada é solto; a tela mostra "pagamento em andamento" com o nome de quem iniciou; o caixa tem "conferir agora" |
| Quem iniciou o Pix sumiu (bateria, foi embora) | o caixa cancela o pagamento pendente pelo mesmo caminho do cliente: cancela no provedor e só solta depois da confirmação; fica gravado quem cancelou. Aí recebe em dinheiro |
| Provedor fora do ar no estorno | o pagamento fica `refunding`: segura os itens, a comanda e o dia não fecham; a conciliação repete e o caixa tem "conferir agora". Nada é cobrado de novo antes de a devolução confirmar |
| Estorno disputando com a aprovação do último pagamento | o `refunding` entrou primeiro: a aprovação não fecha a comanda; entrou depois: o estorno acha a comanda fechada e é recusado antes de qualquer chamada ao provedor |
| Aprovação tardia com a comanda já fechada | estorno automático gravado com a trava que aceita comanda fechada, sem tocar em item; a conciliação repete até confirmar |
| Consulta periódica em curso durante o envio ou a entrada | nada se perde: carrinho, token e aparelho não estão na sessão (decisão 16) |
| Cliente sem internet ao enviar | o Livewire avisa que está sem conexão; o carrinho está no banco, o token está na tela e o reenvio usa o mesmo token |
| Cookie apagado no meio da refeição | a pessoa entra de novo com o código e vira outro aparelho; os itens já pedidos continuam na comanda, e o carrinho não enviado fica com o aparelho antigo |
| Pedido chega com a comanda fechada | recusado com "a comanda fechou, chame o garçom" |
| Duas telas da estação marcam "pronto" | só a primeira muda |
| Servidor reinicia | todo o estado está no banco |
| Agendador parado | só atrasa a conciliação; o caminho da tela cobre |

Limite conhecido: pagamento pendente ou em estorno cujo provedor nunca volta segura as unidades dele e impede o fechamento do dia. A v1 não tem "forçar cancelamento" nem "dar o estorno por feito", porque seriam o caminho para a cobrança dupla e para a devolução que não aconteceu. O cancelamento pelo caixa não é isso: ele passa pelo provedor e espera a confirmação. Outro limite: estorno automático confirmado depois do fechamento do dia não entra na fita daquele dia; fica em `payments` e no registro.

## Portas e ambiente

Só em `127.0.0.1`.

| Porta | Uso |
|---|---|
| 4360 | servidor de desenvolvimento |
| 4361 | PostgreSQL da corrida (`tools/pg`) |
| 4362 | aplicação do teste de navegador (padrão de `E2E_PORT`): T1, T2, T8 e T9 |
| 4363, 4364, 4365 | `E2E_PORT` das tarefas paralelas: 4363 na T4 e depois na T7, 4364 na T5, 4365 na T6 |
| 4366 | clone limpo do QA (T8) e da nova conferência (T9) |
| 4367 | `site/` servido para o teste da página |

O servidor de desenvolvimento e o do teste sobem com `PHP_CLI_SERVER_WORKERS=4` e `--no-reload`, para que duas telas consultando não esperem uma pela outra. SQLite em WAL, `busy_timeout` 5000 e `transaction_mode` `IMMEDIATE` em `config/database.php`. Bancos de teste, para três tarefas rodarem na mesma pasta sem uma apagar as tabelas da outra: `composer check` usa `:memory:` (fixo no `.env.testing`) e não escreve na árvore (`pint --test`); o teste de navegador usa `storage/framework/testing/e2e-<E2E_PORT>.sqlite`; a corrida usa `storage/framework/testing/corrida.sqlite` ou o PostgreSQL da 4361. Ficam em `storage/framework/testing/`, fora do Git, porque `/private/tmp` não existe no Linux do CI.

Em produção: PostgreSQL 18 é o recomendado. MySQL 8.4 ainda não foi testado (o CI está preparado, mas não rodou); até ele passar, o `CHECK`, a trava em `REPEATABLE READ` e as migrações não têm prova lá. HTTPS, `php artisan schedule:work` ou cron para a conciliação. Não precisa de fila.

- **Proxies confiáveis**: atrás de proxy ou balanceador HTTPS, definir `TRUSTED_PROXIES` (lido em `bootstrap/app.php`, com `trustProxies`). Sem isso, todo cliente chega com o endereço do proxy, e o limite de erros do código vira um limite da casa inteira.
- **Provedor**: a v1 só tem o simulado. Com `APP_ENV=production` ela só sobe com `TAPCHECK_DEMO=true`, e nesse modo nenhum dinheiro é recebido de verdade.

## Direção visual

Nome da direção: **bloco de comanda**. A referência é o bloco do garçom com vias carbonadas, o trilho de tíquetes da cozinha e o carimbo de borracha. O celular do cliente é a tela principal.

- **A cor do papel diz de quem é a tela.** 1ª via, branca: cliente e salão. 2ª via, amarela: tíquetes da cozinha e do bar, pendurados num trilho de aço escuro. 3ª via, rosa: caixa e fechamento.
- **Vermelho-tomate é a tinta do formulário**, não fundo de tela: faixa do cabeçalho, pautas, colunas "QTD · DESCRIÇÃO · VALOR", número de série da comanda, carimbo "PAGO" e o botão principal.
- **O conteúdo é datilografado.** Itens, quantidades e valores em Courier Prime, com pontilhado ligando o nome ao preço. Títulos e carimbos em Alfa Slab One. Controles e texto corrido na fonte do sistema.
- **O carimbo é a situação.** "RECEBIDO", "PREPARANDO", "PRONTO", "ENTREGUE", "ESGOTADO" e "PAGO" são carimbos girados entre −8° e 4°, com borda dupla e falha de tinta. Quando a situação muda, o carimbo bate: escala de 1,25 para 1 e opacidade, em 180 ms. A situação sempre vem também em texto.
- **Dividir é destacar canhotos.** A conta termina num picote. A divisão por igual vira N canhotos destacáveis; pegar uma parte destaca o canhoto (220 ms) e ele passa a mostrar o apelido de quem pegou. Por item, cada linha tem a caixinha do formulário, marcada com X.
- **Trilho da estação.** Os tíquetes entram pela direita (200 ms). O que passa do tempo configurado ganha a etiqueta "+12 min" em tomate. Som curto opcional, ligado por um botão.
- Sem foto, sem gradiente, sem cartões iguais em grade, sem emoji, sem bolinha decorativa. Ícones só do Lucide (ISC), em SVG embutido.
- Com `prefers-reduced-motion`, carimbo, canhoto e tíquete aparecem no estado final, sem animação. Sem JavaScript, o cardápio continua legível.
- Não confundir com o `festa` (livro de reservas, papel quente, Bricolage Grotesque): aqui o papel é de via carbonada, a letra é de máquina e a cor aparece como tinta de formulário.
- Antes das telas, a T2 monta `/design-system` (só local) pela skill `front-end-design-system`, com 2 a 4 referências reais anotadas em `docs/design/referencias.md`.
- Página do projeto: na primeira dobra, dois celulares pagando a mesma comanda e o trilho da cozinha, com imagens do produto rodando. Título em Alfa Slab One, grande.

### Tokens

Em `resources/css/app.css`, dentro de `@theme`. Contraste pela fórmula da WCAG 2.1, calculado em 23/12/2026; o pior caso entre os quatro papéis está na tabela.

| Token | Valor | Uso | Contraste |
|---|---|---|---|
| `--color-paper` | `#F7F4EC` | 1ª via: fundo do cliente e do salão | |
| `--color-paper-2` | `#EBE6D9` | cabeçalho de coluna, linha alternada | |
| `--color-via-yellow` | `#F5E6A3` | 2ª via: tíquete da estação | |
| `--color-via-rose` | `#F4D6D0` | 3ª via: caixa e fechamento | |
| `--color-ink` | `#1D1A17` | texto | 12,7:1 no pior papel (rosa); 15,8:1 no `paper` |
| `--color-ink-2` | `#5A5249` | texto secundário | 5,6:1 no pior papel |
| `--color-tomato` | `#C73B12` | botão principal, faixa, carimbo "PAGO", pautas | branco sobre ele 5,2:1; como traço, 3,8:1 no pior papel |
| `--color-tomato-ink` | `#A33007` | texto vermelho sobre qualquer papel | 5,1:1 no pior papel |
| `--color-line` | `#D9D2C3` | pauta decorativa | |
| `--color-line-strong` | `#7F7568` | borda de campo e de caixinha | 3,3:1 no pior papel |
| `--color-ok` | `#1B6436` | carimbo "PRONTO", sucesso | 5,3:1 no pior papel |
| `--color-warn` | `#7A4E00` | carimbo "PREPARANDO", aviso | 5,3:1 no pior papel |
| `--color-focus` | `#1A4FD6` | anel de foco, 2 px com 2 px de afastamento | 4,9:1 no pior papel |
| `--color-steel` | `#22272B` | fundo do trilho da estação | |
| `--color-steel-2` | `#30373C` | barra do trilho, cabeçalho | |
| `--color-steel-ink` | `#ECE8DF` | texto sobre aço | 12,3:1 e 9,9:1 |
| `--color-steel-ink-2` | `#AEB4B8` | texto secundário sobre aço | 7,2:1 e 5,8:1 |
| `--color-steel-tomato` | `#FF8A6E` | atraso e alerta sobre aço | 6,5:1 e 5,2:1 |
| `--color-steel-focus` | `#9DBEFF` | anel de foco sobre aço | 8,1:1 |

| Token | Valor |
|---|---|
| `--font-display` | Alfa Slab One 400 (`public/fonts/`, com `OFL.txt`) |
| `--font-mono` | Courier Prime 400 e 700 (`public/fonts/`, com `OFL.txt`) |
| `--font-sans` | `ui-sans-serif, system-ui, sans-serif` |
| Título | `clamp(2.25rem, 9vw, 4.5rem)`, altura de linha 1 |
| Corpo | 16 px no celular; linha da comanda 16 px em mono, com números tabulares |
| Espaço | escala de 4 px: 4, 8, 12, 16, 24, 32, 48 |
| Raio | 2 px no papel, 6 px no carimbo |
| Sombra do papel | `0 1px 0 rgb(29 26 23 / .08), 0 8px 24px -12px rgb(29 26 23 / .25)` |
| Alvo de toque | 44 px no mínimo |
| Movimento | 180 ms (carimbo), 200 ms (tíquete), 220 ms (canhoto), `cubic-bezier(.2, .8, .2, 1)` |
| Larguras conferidas | 375, 768 e 1440 px |

A tela do cliente tem uma coluna de no máximo 480 px; no computador, a comanda fica centrada como uma folha sobre a mesa. A estação usa a largura toda. Salão, caixa e gerência usam lista à esquerda e folha à direita a partir de 768 px.
