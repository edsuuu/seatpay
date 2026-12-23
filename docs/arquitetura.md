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
| MySQL | 8.4 | só no CI |
| Pest, Larastan, Pint | 5.5.0, 3.16.0, 1.33.0 | teste, análise e estilo |
| Playwright | 1.66.1 | teste de navegador, prints e vídeo, com `channel: 'chrome'` (não baixa navegador) |
| `@fontsource/alfa-slab-one`, `@fontsource/courier-prime` | 5.3.1 | origem dos WOFF2 (OFL-1.1), copiados para `public/fonts/` |

Fica de fora: Fortify (só a equipe entra, e é uma tela), Reverb, Redis, fila, pacote de permissão, Filament e SDK de provedor. O motivo de cada um está em "Decisões".

## Módulos

```
app/Domain/      PHP puro, sem Laravel
  Money                 formata centavos; nenhum float
  EqualSplit            parts(valor, n): partes inteiras, as primeiras levam o centavo que sobra
  OptionSelection       confere grupos (mínimo, máximo, dono) e devolve o preço da unidade
  TablePin              gera e compara o código de 4 dígitos
  BillSummary           total, pago, em pagamento e falta, a partir das linhas
  ItemStatusEnum, PaymentStatusEnum, PaymentMethodEnum, StaffRoleEnum, com as transições permitidas
app/Services/    Regra com transação e Eloquent
  Tables/SessionLock            única porta para mudar dinheiro: trava a comanda e roda o trabalho
  Tables/TableSessionService    abrir, entrar com código, gerar outro código, remover aparelho, fechar
  Orders/OrderService           fazer pedido, cancelar item
  Kitchen/KitchenService        começar, pronto, entregue, esgotado
  Bill/BillService              ler a conta (resumo e o que dá para pagar), dividir por igual, desfazer
  Payments/PaymentService       iniciar, aplicar o estado do provedor, cancelar, estornar, conciliar
  Closing/DayClosingService     fechar o dia e montar o relatório
  Menu/MenuService              cardápio pronto para a tela do cliente e do garçom
app/Gateways/Payments/   Fronteira externa
  PaymentGatewayInterface       createPixCharge, findCharge, findChargeByReference, cancelCharge,
                                refundCharge, parseWebhook
  FakeGateway                   o provedor simulado, com a tabela fake_charges só dele
  ChargeData, WebhookEventData  o que entra e sai da fronteira
app/Livewire/    Telas finas, que só chamam Services
  Guest/      Entry, Menu, Tab (comanda), Bill (conta e divisão), Pay, Receipt
  Station/    Board (trilho de tíquetes), SoldOut
  Floor/      Tables, TableDetail, OrderEntry
  Cashier/    Sessions, SessionDetail, DayClosing, ClosingReport
  Manage/     Menu, Tables, Stations, Staff
  Auth/Login, Simulator/Pix
app/Http/        WebhookController; middlewares: cabeçalhos de segurança (CSP com nonce),
                 aparelho na comanda (EnsureGuestAtTable), papel da equipe
app/Console/     tapcheck:criar-gerente, tapcheck:demo, tapcheck:conciliar (a cada minuto)
tools/pg/        PostgreSQL local para a corrida (pacote npm à parte, fora do npm ci do projeto)
tools/midia/     prints e vídeo do produto
site/            página estática, sem build
```

Regra de dependência: `Domain` não importa nada de fora. `Services` usa `Domain`, modelos e a interface do provedor. `Livewire` e `Http` só chamam `Services`. A interface de pagamento existe por pedido do dono ("mesma interface de um provedor real") e é a única do projeto.

## Dados

Dinheiro é sempre `integer` com sinal, em coluna terminada em `_cents`.

| Tabela | O que guarda | Garantia no banco |
|---|---|---|
| `users` | equipe: nome, e-mail, senha, `role` (gerente, garçom, caixa, estação), `station_id` quando o papel é estação, `is_active` | e-mail único |
| `stations` | Cozinha, Bar | `slug` único |
| `menu_categories` | nome, ordem, estação padrão | |
| `menu_items` | categoria, estação (ou a da categoria), nome, descrição, `price_cents`, `is_available` (falso = esgotado), `is_active` | `CHECK price_cents >= 0` |
| `option_groups`, `options` | grupo por item com `min_select` e `max_select`; opção com `price_delta_cents` | `CHECK price_delta_cents >= 0` |
| `dining_tables` | nome ("Mesa 12"), `qr_token` aleatório de 32 caracteres, `is_active` | `qr_token` único |
| `table_sessions` | a comanda: mesa, `status` (`open`, `closed`), `pin`, `failed_pin_attempts`, `bill_version`, quem abriu e fechou, `total_cents` e `paid_cents` gravados ao fechar, `day_closing_id` | `open_table_id` único: igual à mesa enquanto aberta, nulo depois. É o que impede duas comandas abertas na mesma mesa nos três bancos |
| `guests` | aparelho na comanda: apelido, `revoked_at` | |
| `orders` | um envio: comanda, aparelho ou garçom, `client_token` | `client_token` único |
| `order_items` | **uma linha por unidade**: pedido, comanda, item, estação, `line` (linha dentro do pedido), nome e opções copiados, observação, `price_cents`, `status`, quem cancelou e por quê, `bill_split_id`, `payment_id` | `CHECK price_cents >= 0`; `CHECK` de que `bill_split_id` e `payment_id` não vêm juntos |
| `bill_splits` | divisão por igual: comanda, número de partes, valor dividido | |
| `bill_shares` | parte da divisão: valor, `payment_id` | `CHECK amount_cents > 0` |
| `payments` | comanda, aparelho ou caixa, meio (pix, dinheiro, maquininha), `amount_cents`, `status`, `client_token`, `reference`, `provider_charge_id`, `expires_at`, motivo do estorno | `client_token` e `reference` únicos; `CHECK amount_cents > 0` |
| `payment_events` | avisos recebidos, com `processed_at` nulo até aplicar | único `(provider, event_key)` |
| `fake_charges` | cobranças do provedor simulado | `reference` único |
| `day_closings` | quem e quando, comandas, itens vendidos e cancelados, bruto, por meio, estornado | |

`CHECK`: o construtor de esquema do Laravel não tem. Em PostgreSQL e MySQL entra com `ALTER TABLE ... ADD CONSTRAINT`; no SQLite, que não aceita isso depois de criada a tabela, entra como gatilho `BEFORE INSERT/UPDATE` com `RAISE(ABORT)`. Um teste tenta violar cada regra.

Não há coluna de saldo na comanda aberta. Total, pago e falta saem sempre das linhas (`BillService`), então não existe contador para sair de sincronia. `total_cents` e `paid_cents` só são gravados uma vez, ao fechar, para o relatório.

O carrinho mora na sessão do navegador (item, opções, observação, quantidade), junto com o `client_token` do próximo envio. O aparelho é reconhecido pela sessão do Laravel, que guarda o `guest_id`.

## O modelo da conta

Cada centavo da comanda pertence, a todo momento, a exatamente uma coisa que pode ser paga:

- uma **unidade livre** (`order_items` sem divisão e sem pagamento), ou
- uma **parte** de uma divisão por igual (`bill_shares`).

Um pagamento é um conjunto dessas coisas, e o valor dele é a soma delas. Não existe pagamento "de um valor solto".

- **Por item**: reivindica as unidades marcadas.
- **Por igual**: `BillService` pega as unidades livres daquele momento, marca todas com a divisão e cria N partes com `EqualSplit::parts`. Cada pessoa reivindica uma parte. Item pedido depois fica como unidade livre, fora da divisão, e a tela diz isso.
- **Tudo que falta**: reivindica todas as unidades livres e todas as partes sem dono.

Estados do pagamento: `pending` (vivo), `approved` (vivo), e os encerrados `declined`, `expired`, `canceled` e `refunded`. No código e no banco os valores ficam em inglês; na tela, em português. Quando um pagamento encerra, tudo o que ele reivindicava volta a ficar livre.

A comanda fecha quando não há unidade livre, parte sem dono nem pagamento pendente. Como o fechamento olha as linhas dentro da trava, item novo nunca fica de fora: ou entrou antes e impede o fechamento, ou chega depois e é recusado com "a comanda fechou".

## Fluxo

```
garçom abre a mesa → TableSessionService.open → comanda aberta, código de 4 dígitos
cliente lê o QR → /m/{qr_token} → cardápio (público)
  → código + apelido → TableSessionService.join → guest na sessão do navegador
  → carrinho → "Enviar pedido" → OrderService.place, dentro da SessionLock:
       1. client_token repetido → devolve o pedido que já existe
       2. confere cada linha no banco: item ativo e não esgotado, opções, quantidade
       3. qualquer problema → não cria nada e diz qual
       4. grava o pedido e uma order_items por unidade, com o preço calculado no servidor
estação (consulta a cada 3 s) → tíquete por pedido e estação → Começar → Pronto
garçom → "Para levar" → Entregue
cliente (consulta a cada 4 s) → comanda com a situação de cada item → conta
  → escolhe: tudo, itens ou parte → PaymentService.start, dentro da SessionLock:
       1. client_token repetido → devolve o pagamento que já existe
       2. recalcula o valor pelas linhas; diferente do que a tela mostrou → "a conta mudou"
       3. grava o pagamento pendente e reivindica cada coisa com UPDATE condicional
  → fora da trava: FakeGateway.createPixCharge(reference, valor, vencimento)
  → tela do Pix (QR e copia e cola do simulado), consultando a cada 2 s
  → aviso assinado → WebhookController → payment_events → PaymentService.sync:
       lê o estado no provedor e aplica dentro da SessionLock
         aprovado: pending → approved; nada mais a pagar → comanda fecha, mesa livre
         recusado, vencido, cancelado: encerra e solta o que reivindicava
  → recibo com o carimbo PAGO
caixa → comandas abertas → recebe em dinheiro ou maquininha (PaymentService.start já aprovado),
        estorna, cancela item, fecha comanda sem saldo
caixa → fechamento do dia → DayClosingService.close → relatório e CSV
```

Situação da unidade: `received → preparing → ready → delivered`, e `canceled` a partir de qualquer uma enquanto a unidade não estiver em pagamento nem paga. Cada mudança é `UPDATE ... WHERE status = <de>`; zero linhas afetadas quer dizer que outra tela já mudou.

## Decisões

**1. Trava da comanda: `UPDATE` na linha da sessão como primeira instrução da transação.**
`SessionLock::run($sessionId, $work)` abre a transação, roda `UPDATE table_sessions SET bill_version = bill_version + 1 WHERE id = ? AND status = 'open'` e só então executa o trabalho. No PostgreSQL e no MySQL a linha fica travada até o commit; no SQLite a transação é `IMMEDIATE` e trava a escrita do banco. Zero linhas: a comanda fechou. Pedido, cancelamento, divisão, início e resultado de pagamento, estorno e fechamento passam por ela, e nenhuma chama a rede lá dentro.
Alternativas: `lockForUpdate()` (no SQLite não trava nada, e o teste local passaria sem provar); só `UPDATE` condicional em contadores de saldo (funciona para um número, mas a divisão e o fechamento precisam ler várias linhas de forma consistente); isolamento serializável (exige repetir a transação e muda por banco); trava no Redis (mais um serviço, e a trava pode vencer no meio).
Motivo: uma regra só, igual nos três bancos. A reivindicação continua condicional (`WHERE payment_id IS NULL`, conferindo as linhas afetadas), como segunda barreira para quem esquecer a trava. Provado em `docs/prototipo/`: 40 processos em SQLite e PostgreSQL 18.7, e a versão ingênua cobrou a mesma conta até 40 vezes.

**2. Uma linha por unidade.**
Três chopes viram três `order_items`. Alternativa: linha com quantidade mais uma tabela de unidades (mais uma tabela e duas fontes para o total) ou quantidade paga parcial (reintroduz conta de saldo). Motivo: pagar por item vira reivindicar linhas inteiras, e a soma é exata. A estação agrupa por `line` para mostrar "3× Chope". `ponytail:` até 20 unidades por linha e 50 por pedido; se um dia a casa vender em volume, a saída é a tabela de unidades.

**3. Divisão por igual é uma foto das unidades livres, não um valor.**
Alternativa: pagamento de valor solto sobre o saldo. Rejeitada: depois de alguém pagar "um terço", as unidades continuariam parecendo não pagas para quem divide por item, e as duas formas se atropelariam. Com a foto, por item e por igual convivem (quem sai mais cedo paga os seus; o resto divide o que sobrou) e todo pagamento sabe o que cobre. Custo aceito: item pedido depois da divisão fica fora dela e é pago à parte ou numa nova divisão.

**4. Aviso do provedor é gatilho, não verdade.**
O aviso só diz "olhe a cobrança X". `PaymentService::sync` lê o estado no provedor e aplica. Alternativa: confiar no corpo do aviso (quebra com aviso fora de ordem). Motivo: a ordem de chegada deixa de importar, e o mesmo código serve ao aviso, à tela que consulta e à conciliação. `payment_events` guarda o aviso com `processed_at` nulo e só marca depois de aplicar: repetido já aplicado responde 200; falha na consulta responde 5xx para o provedor reenviar. Quem impede a aplicação dupla é o `UPDATE ... WHERE status = 'pending'`.

**5. Sem cobrança dupla em cinco pontos.**
(a) `client_token` único no pagamento, nascido na sessão do navegador ao abrir a tela de pagar: toque duplo e duas abas devolvem o mesmo pagamento. (b) Reivindicação condicional dentro da trava: dois aparelhos nunca levam a mesma unidade ou parte. (c) `reference` (`tapcheck-<id>`) vai ao provedor como chave de idempotência: repetir a criação devolve a mesma cobrança, e a cobrança cuja resposta se perdeu é achada por `findChargeByReference`. (d) Pagamento só é solto depois que o provedor confirma um estado final (recusado, vencido, cancelado); vencido aqui, primeiro cancela lá. Provedor fora do ar: continua pendente. (e) Aprovação que chega para pagamento já encerrado, o que só acontece se o provedor quebrar o contrato, é estornada sozinha com `refundCharge` e registrada.

**6. A mesa só pede com comanda aberta pelo salão e código de 4 dígitos.**
O QR impresso é fixo e só identifica a mesa. Alternativas: QR novo a cada comanda (exige imprimir ou o garçom mostrar a tela a cada mesa); aprovação do garçom para cada aparelho (atrito a cada pessoa que chega); só o QR (quem fotografou pede de casa). Motivo: o código muda a cada comanda, cabe na cabeça e aparece na tela de quem já entrou, para os amigos entrarem. Contra força bruta: 8 erros bloqueiam a entrada daquela comanda até o garçom gerar outro código, e 5 tentativas por minuto por endereço. O código fica em texto no banco porque o garçom precisa vê-lo e ele morre com a comanda. O garçom remove aparelho; o gerente troca o `qr_token`.

**7. A comanda fecha sozinha quando zera.**
Alternativa: ficar "quitada" até o garçom fechar. Motivo: o código morre junto com a conta e a mesa libera sem depender de ninguém. Quem quiser pedir mais chama o garçom, que abre outra. Itens ainda não entregues continuam na estação e em "Para levar". Comanda sem nenhum item é fechada à mão.

**8. Tempo real por consulta periódica (`wire:poll`).**
Alternativa: Reverb com WebSocket (mais um processo para subir, vigiar e proteger). Motivo: uma casa tem dezenas de telas, não milhares, e 2 a 5 s de atraso servem para comanda. `ponytail:` teto na casa de algumas centenas de aparelhos consultando ao mesmo tempo; a saída é trocar a consulta por eventos do Reverb, sem mexer nos serviços.

**9. Só Pix no celular; dinheiro e maquininha no caixa.**
Alternativa: cartão no celular. Exige o SDK de um provedor para o número do cartão nunca passar pelo servidor, e a v1 só tem o simulado. Motivo: nenhum dado de cartão existe no sistema.

**10. Provedor simulado com o contrato de um real.**
`FakeGateway` guarda as cobranças em `fake_charges`, que nenhuma outra classe lê. A tela `/simulador/pix/{cobrança}` faz o papel do banco do cliente: pagar, recusar, deixar vencer. O aviso sai assinado (`X-Signature: t=<segundos>,v1=<HMAC-SHA256 de "t.corpo">`, tolerância de 5 minutos) e é entregue por dentro da aplicação, passando pela rota de verdade. `ponytail:` entrega por dentro porque o servidor embutido do PHP pode ter um processo só; um provedor real chama pela rede. O simulado tem dois modos de teste: "cobra e derruba a resposta" e "aprova depois de cancelado".

**11. Entrada da equipe sem Fortify.**
Uma tela com `Auth::attempt`, limite de tentativas e papel em `users.role`. Não há cadastro aberto nem recuperação por e-mail: o gerente cria a pessoa e redefine a senha. Alternativa: Fortify (traz cadastro, recuperação e dois fatores que a v1 não usa).

**12. Cardápio sem foto.**
A identidade é a comanda de papel: o cardápio é tipográfico. Alternativa: envio de imagem (validação, armazenamento e 24 fotos de exemplo que não podem ser quadrado cinza). Fica para depois.

**13. Fechamento do dia só com tudo fechado.**
`DayClosingService::close` recusa com comanda aberta ou pagamento pendente e lista quais. Alternativa: fechar o que já fechou e deixar o resto para o dia seguinte (o faturamento de uma noite se dividiria em dois relatórios). Dois caixas ao mesmo tempo: o fechamento marca as comandas com `UPDATE ... WHERE day_closing_id IS NULL`; quem não marcou nenhuma desfaz e avisa que já foi fechado.

**14. CSP com nonce e Livewire em `csp_safe`, desde a primeira tarefa.**
Apelido e observação são texto do cliente que aparece na tela da equipe. O Blade escapa; a CSP é a segunda barreira. O modo padrão do Livewire exige `unsafe-eval`; o `csp_safe` existe na 4.4.13 e já roda em outro projeto desta máquina. O teste de navegador falha com qualquer violação no console.

**15. Projeto único por casa.**
Sem multi-inquilino. Uma instalação, um restaurante.

## Segurança

- **Fronteira do cliente**: toda ação confere, no servidor, que o `guest_id` da sessão pertence a uma comanda aberta e não foi removido. Identificadores vindos da tela (unidade, parte, pagamento) são conferidos contra a comanda do aparelho. Propriedade pública do Livewire é tratada como entrada.
- **Preço e valor** saem do banco. O navegador manda só identificadores, quantidades e o valor que viu, usado apenas para avisar que a conta mudou.
- **Código da mesa**: `random_int`, comparação com `hash_equals`, bloqueio e limite por endereço (decisão 6).
- **Equipe**: rotas com `auth` e `can:` por papel, fechadas por padrão. Um teste percorre a matriz inteira.
- **Aviso de pagamento**: HMAC com segredo em `.env`, carimbo de tempo com tolerância, evento único. Rota fora do CSRF e com limite de requisições.
- **Entrada de texto**: apelido até 20 caracteres, observação até 140, validados e escapados.
- **Cabeçalhos**: CSP com nonce, `X-Content-Type-Options`, `Referrer-Policy`, `frame-ancestors 'none'`. Cookie de sessão `HttpOnly`, `SameSite=Lax` e `Secure` em produção.
- **Simulador**: a tela só existe com o provedor `fake`, e a faixa "pagamento simulado" não pode ser desligada nesse modo.
- **Dados pessoais**: só o apelido. Nenhum CPF, telefone ou e-mail de cliente.
- **Registro**: canais `pagamentos` e `salao`, mensagem fixa com nível, exceção no contexto, segredo e assinatura mascarados. O histórico de dinheiro é a própria tabela `payments`; cancelamento e estorno guardam quem fez e o motivo.

## Falhas

| Falha | O que acontece |
|---|---|
| Banco ocupado (SQLite) | `busy_timeout` de 5 s; estourou, a ação é desfeita, registrada, e a tela pede para tentar de novo |
| Provedor fora do ar ao criar a cobrança | o pagamento fica pendente; a conciliação procura pela referência; depois de 60 s sem achar, cancela e solta |
| Aviso perdido | a tela do Pix consulta a cada 2 s; `tapcheck:conciliar` relê os pendentes a cada minuto; abrir a conta relê até 3 pendentes vencidos, então não depende do agendador |
| Provedor fora do ar ao vencer | nada é solto; a tela mostra "pagamento em andamento" com o nome de quem iniciou; o caixa tem "conferir agora" |
| Cliente sem internet ao enviar | o Livewire avisa que está sem conexão; o carrinho continua na sessão e o reenvio usa o mesmo token |
| Cookie apagado no meio da refeição | a pessoa entra de novo com o código e vira outro aparelho; os itens dela continuam na comanda |
| Pedido chega com a comanda fechada | recusado com "a comanda fechou, chame o garçom" |
| Duas telas da estação marcam "pronto" | só a primeira muda |
| Servidor reinicia | todo o estado está no banco |
| Agendador parado | só atrasa a conciliação; o caminho da tela cobre |

Limite conhecido: pagamento pendente cujo provedor nunca volta segura as unidades dele. A v1 não tem "forçar cancelamento", porque seria o caminho para a cobrança dupla.

## Portas e ambiente

Só em `127.0.0.1`.

| Porta | Uso |
|---|---|
| 4360 | servidor de desenvolvimento |
| 4361 | PostgreSQL da corrida (`tools/pg`) |
| 4362 | aplicação do teste de navegador (padrão de `E2E_PORT`) |
| 4363, 4364, 4365 | `E2E_PORT` das tarefas paralelas: 4363 na T4 e depois na T8 e na T9, 4364 na T5, 4365 na T6 |
| 4366 | clone limpo do QA |
| 4367 | `site/` servido para o teste da página |

O servidor de desenvolvimento e o do teste sobem com `PHP_CLI_SERVER_WORKERS=4` e `--no-reload`, para que duas telas consultando não esperem uma pela outra. SQLite em WAL, `busy_timeout` 5000 e `transaction_mode` `IMMEDIATE` em `config/database.php`. O banco do teste de navegador e o da corrida ficam em `storage/framework/testing/`, fora do Git, porque `/private/tmp` não existe no Linux do CI.

Em produção: MySQL 8.4 ou PostgreSQL 18, HTTPS, `php artisan schedule:work` ou cron para a conciliação. Não precisa de fila.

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
