# tapcheck: plano de implementação

> Para quem executa: tarefa por tarefa, com teste primeiro. Leia antes `../programa/pedidos/tapcheck.md`, `docs/objetivo.md` e `docs/arquitetura.md`; este plano não repete o que está lá.

**Objetivo:** a mesa lê o QR, pede, acompanha e paga pelo celular, dividindo por item ou por igual, sem cobrar duas vezes, sem deixar item de fora e sem deixar gente de fora pedir na mesa dos outros. Cozinha, bar, garçom e caixa têm cada um a sua tela.

**Stack:** PHP 8.4, Laravel 13.49.0, Livewire 4.4.13, `bacon/bacon-qr-code` 3.1.1, Tailwind 4.3.5, Vite 8.4.5, SQLite 3.54. Corrida em PostgreSQL 18.7 (`embedded-postgres` 18.7.0-beta.19, só em `tools/pg/`). CI preparado para PostgreSQL 18 e MySQL 8.4; sem push ele não roda, então MySQL é "ainda não testado" em todo texto do projeto. Teste: Pest 5.5.0, Larastan 3.16.0, Pint 1.33.0, Playwright 1.66.1 com o Chrome instalado. Fontes: Alfa Slab One e Courier Prime (`@fontsource` 5.3.1, OFL).

**Skills:** `ponytail`, `clean-code`, `clean-architecture`, `system-design`, `style-edsu`, `laravel-best-practices`. Nas telas e na página, `front-end-design-system`.

## Fluxo

T1 fio completo → (T2 identidade e cliente ∥ T3 dinheiro completo) → (T4 conta dividida no celular ∥ T5 estação e salão ∥ T6 caixa, fechamento e gerência) → T7 repositório, CI, página e mídia → T8 testes de ponta a ponta e QA → T9 conserto e nova conferência

O programa aceita no máximo 9 tarefas. Para caber a rodada de conserto depois do QA, o testador e o QA viraram uma tarefa só (T8, que não conserta), a mídia foi para a tarefa da página (T7) e a T9 conserta o que a T8 achou e confere de novo.

Resultado esperado: os 37 critérios de `docs/objetivo.md` com comando e saída em `docs/validacao.md`, e `site/` com prints e vídeo do produto.

## Regras globais

- Três prefixos, usados nas provas abaixo. Servidor não usa `vez`.
  - `PESADO` = `python3 ../programa/bin/vez pesado 3`: `composer install`, `composer check`, `composer corrida`, `composer corrida:pg`, `npm ci`.
  - `APP` = `python3 ../programa/bin/vez tapcheck 1 python3 ../programa/bin/vez pesado 3`: `npm run build` e `npm run e2e` (que faz o build antes). Uma vaga só para o projeto, porque esses comandos escrevem em `public/build` e sobem a aplicação do teste.
  - `TELA` = `python3 ../programa/bin/vez tapcheck 1 python3 ../programa/bin/vez tela 1`: prints e vídeo, sempre com navegador sem janela e perfil próprio em pasta temporária.
- Portas só as de `docs/arquitetura.md` (4360 a 4367), em `127.0.0.1`. O teste de navegador lê a porta de `E2E_PORT` (4362 por padrão), cria o SQLite em `storage/framework/testing/e2e-<E2E_PORT>.sqlite` a cada execução e não reaproveita servidor de pé.
- Bancos de teste: `.env.testing` fixa `DB_DATABASE=:memory:` e é o que o `composer check` usa; ele roda `pint --test`, Larastan e Pest e não escreve na árvore, então três tarefas podem rodá-lo ao mesmo tempo na mesma pasta. A corrida usa `storage/framework/testing/corrida.sqlite` (ou o PostgreSQL da 4361) e o teste de navegador usa o arquivo da própria porta. Quem sobe servidor, PostgreSQL ou navegador encerra pelo PID, em `finally` ou `trap`, mesmo quando o teste falha, e confere no fim.
- Temporários só em `mktemp -d /private/tmp/tapcheck-XXXXXX`. Apagar só pelo caminho escrito por extenso.
- Nenhuma dependência além da stack. Versões exatas; `composer.lock` e `package-lock.json` versionados.
- Dinheiro é `int` em centavos, em coluna terminada em `_cents`. Nenhum `float` no caminho do dinheiro.
- Tudo que muda dinheiro passa por `SessionLock::run`, que no fim confere "zerou, fecha". `SessionLock::runEvenIfClosed` é só do estorno da aprovação tardia. Nenhuma chamada de rede lá dentro. `lockForUpdate()` não é garantia: no SQLite não trava. Unidade e parte só entram em pagamento por `UPDATE` condicional, conferindo as linhas afetadas.
- Carrinho, `client_token` e aparelho nunca na sessão do Laravel (decisão 16 da arquitetura): o `Store::save()` regrava a sessão inteira e a consulta periódica desfaz a escrita. Um teste de arquitetura cobre.
- Estorno sempre em duas etapas, com `refunding` (decisão 17). Nenhum caminho devolve dinheiro no provedor sem antes gravar o estado, e nenhum solta item antes de o provedor confirmar.
- Teste da corrida não usa `RefreshDatabase` (a transação esconde os dados dos outros processos) nem `:memory:`: usa banco em arquivo ou PostgreSQL, com `migrate:fresh`.
- As migrações deste projeto estão autorizadas pelo dono. A T1 cria o esquema inteiro de `docs/arquitetura.md`. Tabela ou coluna fora dele: registre o motivo antes de criar. Chave estrangeira de `bill_split_id` e `payment_id` sem `ON DELETE SET NULL` nem `CASCADE` (o MySQL recusa `CHECK` nessas colunas).
- Estilo `style-edsu`: `declare(strict_types=1)`, classes `final`, retorno cedo, sem abreviação, `Log::channel(...)`, rota de tela com `Route::view()` e Blade intermediária, `mount()` primeiro e `render()` por último, sem `@php` na Blade, classe condicional com `@class`, código e valores do banco em inglês, tela em português.
- Dado de exemplo é fictício; nenhum e-mail, nome ou caminho do dono em arquivo, print, vídeo ou commit. Caminho sempre relativo.
- Decisão tomada durante a tarefa vai em `docs/decisoes/T<n>.md` (um arquivo por tarefa, para tarefas paralelas não escreverem no mesmo).
- Commits locais, pequenos, uma linha (`feat: ...`, `fix: ...`), só com os seus arquivos (`git commit -- <arquivos>`), sem coautoria de IA, sem push.
- Simplificação consciente leva comentário `ponytail:` com o teto e a saída.
- O que não foi executado é escrito como não testado. Vale para o MySQL e para o CI inteiro, que não roda sem push: nenhum texto diz "provado no CI".
- Quem entrega tela roda `tools/midia/prints.mjs <grupo>`, olha as imagens em 375, 768 e 1440 px, corrige e guarda em `docs/evidencias/design/`.

## Quem mexe em quê nas tarefas paralelas

| Grupo | Tarefa | Arquivos |
|---|---|---|
| T2 ∥ T3 | T2 | `resources/**`, `public/**`, `vite.config.js`, `app/Livewire/**`, `app/Services/{Menu,Cart}/**`, `tools/midia/**`, `docs/design/**`, `tests/Feature/Guest/**`, `tests/e2e/cliente.spec.ts` |
| | T3 | `app/Domain/**`, `app/Services/{Tables,Orders,Kitchen,Bill,Payments,Closing}/**`, `app/Gateways/**`, `app/Console/Commands/Reconcile.php`, `routes/console.php`, `config/**`, `tests/{Unit,Corrida}/**`, `tests/Feature/{Bill,Payments,Closing,Orders,Tables}/**`. Não roda build nem teste de navegador |
| T4 ∥ T5 ∥ T6 | T4 | `app/Livewire/Guest/{Bill,Pay}.php` e as views delas, `resources/css/guest.css`, `resources/js/guest/**`, `routes/mesa.php`, `resources/views/design-system/guest.blade.php`, `tools/midia/grupos/conta.json`, `tests/Feature/Guest/{Bill,Pay}/**`, `tests/e2e/conta.spec.ts`. `E2E_PORT=4363` |
| | T5 | `app/Livewire/{Station,Floor}/**` e as views, `resources/css/{station,floor}.css`, `resources/js/station/**`, `routes/{estacao,salao}.php`, `resources/views/design-system/{station,floor}.blade.php`, `tools/midia/grupos/salao.json`, `tests/Feature/{Station,Floor}/**`, `tests/e2e/salao.spec.ts`. `E2E_PORT=4364` |
| | T6 | `app/Livewire/{Cashier,Manage}/**` e as views, `app/Services/Manage/**` (só para o que tiver regra; cadastro simples usa o modelo direto), `resources/css/{cashier,manage}.css`, `routes/{caixa,gerencia}.php`, `app/Http/Controllers/ClosingExportController.php`, `app/Console/Commands/Demo.php`, `resources/views/design-system/cashier.blade.php`, `tools/midia/grupos/caixa.json`, `tests/Feature/{Cashier,Manage}/**`, `tests/e2e/caixa.spec.ts`. `E2E_PORT=4365` |

T7, T8 e T9 rodam uma de cada vez. T7: `E2E_PORT=4363` e a página na 4367. T8 e T9: porta 4362 e clone limpo na 4366.

Congelados depois da T1: `app/Http/**` (menos o controlador de exportação da T6), `app/Providers/**`, `bootstrap/**`, `.env.testing`, `tests/e2e/support/**`, `playwright.config.ts`, `database/**`, `lang/**`. Congelados depois da T2: `resources/css/app.css` (tokens), `resources/views/components/**`, `vite.config.js` (a T2 já lista todas as entradas de CSS e JS das tarefas seguintes, com os arquivos vazios), `tools/midia/prints.mjs`. Faltou componente: crie no espaço da sua tarefa e registre. A T9 roda sozinha e é a única que pode mexer em arquivo congelado; se mexer em migração, roda a corrida de novo.

A T3 mantém as assinaturas públicas que as telas da T1 chamam; parâmetro novo entra opcional, e quem liga na tela são a T4, a T5 e a T6. Em tarefa paralela, falha de estilo, análise ou teste em arquivo de outra não é sua: confira com `git status` e rode a prova de novo no fim.

## Tarefas

### T1: fio completo, do QR ao recibo pago

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** nada.
- **Arquivos:** projeto Laravel (criado numa pasta temporária e trazido para cá, preservando `docs/` e `.git`); `.env.example`, `.env.testing` (com `:memory:`); `config/tapcheck.php` (inclui o limite de 5 erros por minuto por comanda e endereço), `config/database.php` (SQLite com WAL, `busy_timeout` e `transaction_mode` IMMEDIATE), `config/livewire.php` (`csp_safe` ligado, componente em classe), `config/logging.php` (canais `pagamentos` e `salao`); todas as migrações de `docs/arquitetura.md`, com os `CHECK` nos três bancos; `app/Domain/**`; `app/Services/{Tables/SessionLock,Tables/TableSessionService,Orders/OrderService,Cart/CartService,Kitchen/KitchenService,Bill/BillService,Payments/PaymentService,Menu/MenuService}.php`; `app/Providers/AppServiceProvider.php` (liga o provedor e recusa o `fake` em produção sem `TAPCHECK_DEMO=true`); `bootstrap/app.php` (proxies confiáveis por `TRUSTED_PROXIES`); `app/Gateways/Payments/**` (interface completa; `FakeGateway` com criar, ler, buscar por referência, cancelar, estornar e aviso assinado); `app/Http/**` (aviso, CSP com nonce, aparelho na comanda pelo cookie `tapcheck_guest`, papel da equipe); `app/Console/Commands/{CreateManager,Demo}.php`; `app/Livewire/{Auth/Login,Guest/{Entry,Menu,Tab,Bill,Pay,Receipt},Station/Board,Floor/Tables,Simulator/Pix}.php` com telas simples; `routes/{web,mesa,estacao,salao,caixa,gerencia,pagamentos}.php` (as que ainda não têm tela ficam só com os middlewares); `database/seeders/DemoSeeder.php` (2 estações, 5 categorias, 24 itens com opções, 12 mesas, 5 pessoas da equipe, tudo fictício); `lang/pt_BR/validation.php`; `tools/pg/**`; `composer.json` com `check`, `corrida` e `corrida:pg`; `package.json` com `e2e`; `playwright.config.ts`, `tests/e2e/support/test.ts` (qualquer violação de CSP ou erro de script derruba o teste), `tests/e2e/fio.spec.ts`; `tests/{Unit,Feature,Corrida}/**`; `phpunit.xml`, `phpunit.corrida.xml`, `phpstan.neon`, `pint.json`.
- **Resultado:** numa instalação nova, o garçom entra, abre a mesa 1 e vê o código. Dois navegadores abrem o endereço do QR, entram com o código e pedem: um item de cozinha com opções e um de bar. Cada estação vê as suas linhas, marca "preparando" e "pronto". O garçom marca "entregue". Um dos aparelhos paga tudo com o Pix simulado, aprovado no simulador; a comanda fecha sozinha, o recibo mostra "PAGO" e a mesa volta a livre. Toda mudança de dinheiro já passa pela `SessionLock`, com o `closeIfSettled` no fim; o aviso é assinado e relido no provedor; as telas rodam sob a CSP. O esquema já nasce completo, com `refunding`, `late_approved_at`, `request_hash`, `cart_lines`, `guests.token_hash` e o identificador aleatório do simulador, porque `database/**` congela aqui. Carrinho, token e aparelho já nascem fora da sessão do Laravel.
- **Testes que não podem faltar:** 40 processos pedindo, pagando tudo, repetindo aviso e fechando a mesma comanda, com os invariantes do critério 14; contraprova com ler-e-gravar; dois processos abrindo a mesma mesa (uma comanda); `client_token` repetido em pedido e em pagamento, e repetido com conteúdo diferente (recusado, nunca sucesso); consulta e envio intercalados na mesma sessão do navegador (uma requisição carrega a sessão com o `Store` e o `FileSessionHandler` do framework, a entrada e o envio acontecem, a primeira termina e regrava: o carrinho segue vazio, o aparelho segue reconhecido, e um item posto depois vira um segundo pedido na estação); teste de arquitetura sem escrita na sessão em `app/Livewire/Guest` e `app/Services`; preço adulterado, opção de outro item, grupo obrigatório vazio, item esgotado; código errado 8 vezes bloqueia; oito entradas com o código certo, seguidas, do mesmo endereço, entram todas; o sexto erro no minuto, na mesma comanda e endereço, recebe 429, e erro em outra comanda não conta; provedor `fake` com `APP_ENV=production` não sobe e diz por quê, e sobe com `TAPCHECK_DEMO=true`; pessoa do Bar chamando o `KitchenService` em linha e em item da Cozinha não muda nada; aparelho da mesa A agindo na mesa B; assinatura errada e vencida; aviso repetido; cada `CHECK` violado, inclusive preço zero e parte zero; coluna de dinheiro só inteira e nenhum `float` em `app/Domain` e `app/Services`; o e2e `fio`, com dois contextos, falha com qualquer violação de CSP.
- **Prova:** `PESADO composer check && PESADO composer corrida && PESADO composer corrida:pg && APP npm run e2e -- fio`
- **Critérios:** 2, 3, 4, 6, 10, 17, 21, 25 (abrir a mesa), 31 (CSP), 33 (recusa em produção), e o esqueleto de 1, 5, 7, 8, 9, 14, 22 e 23.

### T2: identidade e telas do cliente

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T1.
- **Arquivos:** `resources/css/app.css` (tokens em `@theme`) e os CSS por área (`guest`, `station`, `floor`, `cashier`, `manage`; só o `guest` com conteúdo); `vite.config.js` com todas as entradas; `public/fonts/` (Alfa Slab One e Courier Prime em WOFF2, com `OFL.txt`); `resources/views/components/{ui,icon,layouts}/**` (folha, linha de comanda, carimbo, picote, faixa de simulado, campo, botão, aviso; moldura do cliente, da equipe e da estação); rota e views de `/design-system` (só local), com uma seção por área em arquivo próprio; `docs/design/referencias.md`; `app/Livewire/Guest/{Entry,Menu,Tab,Bill,Pay,Receipt}.php` e as views; `app/Livewire/Auth/Login.php` e a view; `app/Services/Menu/MenuService.php`, `app/Services/Cart/CartService.php`; `resources/js/**`; `tools/midia/prints.mjs` e `tools/midia/grupos/cliente.json`; `tests/Feature/Guest/**`, `tests/e2e/cliente.spec.ts`; `docs/evidencias/design/**`.
- **Resultado:** o celular do cliente vira o bloco de comanda de `docs/arquitetura.md`. Entrada com código e apelido; cardápio tipográfico por categoria, com esgotado carimbado; folha de opções com mínimo e máximo visíveis e preço somando; carrinho com observação e quantidade, guardado em `cart_lines` (sobrevive a recarregar a página); envio com retorno claro, inclusive o aviso de "este pedido já foi enviado" quando o token repetido traz conteúdo diferente; comanda com cada linha datilografada e o carimbo da situação batendo quando muda; conta e pagamento de "tudo" já na identidade; recibo com "PAGO" e picote; faixa de simulado. Todos os estados: sem comanda aberta, código errado e bloqueado, cardápio vazio, enviando, sem conexão, erro de validação por linha, nome e observação longos, comanda com 40 linhas. Sem JavaScript, o cardápio continua legível.
- **Prova:** `PESADO composer check && APP npm run e2e -- cliente && TELA node tools/midia/prints.mjs cliente`, mais os prints olhados um a um e guardados em `docs/evidencias/design/`: entrada, cardápio, opções, carrinho, comanda, pagamento e recibo em 375, 768 e 1440 px, e `/design-system` inteiro.
- **Critérios:** 1, 5 e 7 (tela), 8, 9, 32 (cliente), 33.

### T3: dinheiro completo

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** T1.
- **Arquivos:** os da T3 na tabela de paralelas. Em especial `app/Domain/{EqualSplit,BillSummary}.php`; `app/Services/Bill/BillService.php` (o que dá para pagar, dividir, desfazer); `app/Services/Payments/PaymentService.php` (iniciar por itens, por parte e por tudo; dinheiro e maquininha já aprovados; cancelar; vencer; estornar; conciliar); `app/Services/Orders/OrderService.php` (cancelar item); `app/Services/Tables/TableSessionService.php` (fechar à mão, gerar outro código, remover aparelho); `app/Services/Closing/DayClosingService.php`; `FakeGateway` com os modos "cobra e derruba a resposta", "aprova depois de cancelado" e "fora do ar no estorno"; `app/Console/Commands/Reconcile.php` e o agendamento.
- **Resultado:** os serviços cobrem o modelo da conta inteiro. Pagar por item; dividir as unidades livres em N partes e pagar parte; "tudo que falta" com unidades e partes juntas; desfazer divisão sem parte reivindicada; recebimento no caixa pelo mesmo caminho; cancelamento por quem iniciou ou pelo caixa e vencimento que só soltam depois de o provedor confirmar; cobrança de resposta perdida achada pela referência; estorno pelo caixa em duas etapas (`approved → refunding` na trava, `refundCharge` fora, `refunding → refunded` e soltura depois da confirmação), repetido pela conciliação; dinheiro e maquininha estornados numa trava só; aprovação fora de hora estornada sozinha por `runEvenIfClosed`, com a comanda aberta ou fechada, sem tocar em item; divisão recusada com valor menor que N centavos; cancelar item nos quatro casos (livre, em pagamento, pago, dentro de divisão com as partes recalculadas, parte zero apagada e divisão sem item desfeita); `closeIfSettled` fechando a comanda quando o cancelamento zera o que falta; fechar comanda sem saldo, recusado com pagamento pendente ou em estorno; fechamento do dia com totais por meio e dados do CSV. Não toca em tela.
- **Testes que não podem faltar:**
  - 40 processos na mesma unidade e na mesma parte; a corrida completa do critério 14 com pedido, divisão, itens, partes, recusa, aviso repetido, cancelamento de item, estorno e fechamento; a contraprova;
  - propriedade do `EqualSplit` para N de 2 a 20 e valores de N a 100.000 centavos: soma exata, diferença máxima de 1 centavo e nenhuma parte zero; valor menor que N é recusado;
  - pedido que entra enquanto um "tudo" está pendente: aprovado, a comanda continua aberta com o item novo em falta;
  - "a conta mudou": o valor recalculado difere do que a tela mandou e nenhum pagamento nasce;
  - provedor fora do ar ao vencer: nada é solto; ao voltar, cancela lá e solta aqui;
  - "cobra e derruba a resposta": uma cobrança só no provedor, achada pela referência; "aprova depois de cancelado": estorno automático, pago nunca maior que o total;
  - cancelar item dentro de divisão: a soma das partes continua igual à soma das unidades cobertas; com as partes em aberto insuficientes, o cancelamento é recusado; item de valor igual ao das partes em aberto apaga essas partes sem gravar zero; cancelar todos os itens desfaz a divisão;
  - dois de três itens pagos e o garçom cancela o terceiro: a comanda fecha sozinha e a mesa fica livre; com tudo cancelado e nenhum pagamento aprovado, não fecha sozinha;
  - estorno disputando com a aprovação do último pagamento, nas duas ordens: ou a comanda fica aberta com os itens de volta depois da confirmação, ou o estorno é recusado sem nenhuma chamada ao provedor. Nunca "aprovado" com dinheiro devolvido;
  - provedor fora do ar no estorno: fica `refunding`, itens presos, comanda e dia não fecham; ao voltar, a conciliação conclui e solta; `refundCharge` repetido gera um estorno só;
  - dois caixas estornando o mesmo pagamento: um estorno;
  - aprovação tardia com a comanda já fechada, e também depois do fechamento do dia: `refunding` com `late_approved_at`, depois `refunded`; itens intocados, comanda continua fechada, pago nunca maior que o total; com o provedor fora do ar, a conciliação repete;
  - caixa cancela o Pix pendente de um cliente: cancela no provedor e só então solta; provedor fora do ar, nada é solto;
  - fechamento do dia: recusa com comanda aberta, com pagamento pendente e com estorno em curso; total por meio igual à soma dos aprovados e à soma dos totais das comandas; dois processos fechando geram um fechamento.
- **Prova:** `PESADO composer check && PESADO composer corrida && PESADO composer corrida:pg`
- **Critérios:** 11 a 16, 18, 19, 20, e a parte de serviço de 26, 27 e 28.

### T4: conta dividida no celular

- **Papel, modelo, effort:** dev-front, opus, medium. **Depende de:** T2, T3.
- **Arquivos:** os da T4 na tabela de paralelas.
- **Resultado:** a tela da conta oferece "pagar o que falta", "escolher itens" (caixinhas de formulário; os itens do próprio aparelho vêm marcados; unidade em pagamento por outro aparece travada, com o apelido) e "dividir por igual" (escolha de 2 a 20, canhotos destacáveis, pegar uma parte, desfazer enquanto ninguém pegou, itens pedidos depois mostrados fora da divisão). A tela do pagamento cobre: aguardando, com QR, copia e cola e contagem do vencimento; aprovado, com o carimbo; recusado; vencido; cancelar; "a conta mudou"; "fulano está pagando"; e o restante depois de um pagamento parcial. Dois aparelhos veem a mesma conta mudar em até 5 s.
- **Testes que não podem faltar:** e2e com dois contextos em 375 px: um paga os próprios itens enquanto o outro tenta marcar os mesmos; divisão em 3 com dois aparelhos pegando partes e o terceiro canhoto pago por "o que falta"; pedido novo durante o pagamento de "tudo"; Pix recusado e pago na segunda tentativa.
- **Prova:** `PESADO composer check && E2E_PORT=4363 APP npm run e2e -- conta && E2E_PORT=4363 TELA node tools/midia/prints.mjs conta`
- **Critérios:** 9, 11, 12 e 16 (tela), 18 (tela), 32 (conta e pagamento), 33.

### T5: estação e salão

- **Papel, modelo, effort:** dev-front, sonnet, high. **Depende de:** T2, T3.
- **Arquivos:** os da T5 na tabela de paralelas.
- **Resultado:** a estação mostra o trilho de aço com os tíquetes em via amarela, um por pedido e estação, com mesa, apelido, linhas agrupadas ("3× Chope"), opções, observação e tempo; "Começar" e "Pronto"; etiqueta de atraso; som opcional; tela de esgotados da estação; estados vazio e com 30 tíquetes. O salão mostra as mesas (livre, aberta, com item pronto, pagando), abre mesa com o código grande, gera outro código, remove aparelho, mostra a comanda da mesa, lança pedido pelo cliente com o mesmo cardápio e o mesmo serviço, lista "Para levar" e marca entregue, cancela item com motivo e fecha mesa sem consumo.
- **Testes que não podem faltar:** duas telas da estação tocando "Pronto" no mesmo tíquete; pedido misto dividido entre cozinha e bar; esgotado marcado na estação aparece no cardápio; dois garçons abrindo a mesma mesa; aparelho removido não pede mais; pessoa logada no Bar que envia pelo Livewire o identificador de uma linha da Cozinha, ou de um item da Cozinha para esgotar, não muda nada.
- **Prova:** `PESADO composer check && E2E_PORT=4364 APP npm run e2e -- salao && E2E_PORT=4364 TELA node tools/midia/prints.mjs salao`
- **Critérios:** 22, 23, 24, 25, 32 (estação e salão).

### T6: caixa, fechamento do dia e gerência

- **Papel, modelo, effort:** dev-back, sonnet, high. **Depende de:** T2, T3.
- **Arquivos:** os da T6 na tabela de paralelas.
- **Resultado:** o caixa, em via rosa, lista as comandas abertas com total, pago e falta; abre a comanda; recebe em dinheiro ou maquininha (tudo, itens ou parte); estorna, com o pagamento aparecendo "em estorno" até o provedor confirmar; cancela o Pix pendente que um cliente iniciou e largou; cancela item; confere na hora pagamento pendente e estorno em curso; fecha comanda sem saldo. O fechamento do dia mostra o que impede (comandas abertas, pendentes e estornos em curso), gera a fita com totais por meio, estornos, comandas, itens vendidos e cancelados, e exporta CSV com o texto de pessoa protegido contra fórmula. A gerência cuida de cardápio (categoria, item, grupo de opções, opção, estação, arquivar), mesas (criar, arquivar, trocar QR, folha de QR para imprimir), estações e equipe (criar, papel, redefinir senha, desativar). `tapcheck:demo --movimento` gera uma noite de exemplo pelos serviços reais, com semente fixa, para prints e para a página. Toda rota com `can:`.
- **Testes que não podem faltar:** matriz de todas as rotas da equipe por papel e por cliente; recebimento no caixa disputando com Pix do cliente na mesma unidade; fita do fechamento batendo com a soma dos pagamentos; CSV com uma linha por pagamento e valores em centavos e em reais; apelido `=1+1` e `@SUM(A1)` saem no CSV com apóstrofo na frente; preço zero recusado no cadastro de item; caixa cancela Pix pendente de cliente e recebe o mesmo item em dinheiro; QR trocado deixa o antigo sem efeito; item arquivado some do cardápio e continua nas comandas antigas.
- **Prova:** `PESADO composer check && E2E_PORT=4365 APP npm run e2e -- caixa && E2E_PORT=4365 TELA node tools/midia/prints.mjs caixa`
- **Critérios:** 26, 27 (tela), 28, 29, 30, 32 (caixa e fechamento).

### T7: repositório, CI, página e mídia

- **Papel, modelo, effort:** dev-front, sonnet, high. **Depende de:** T4, T5, T6.
- **Arquivos:** `README.md`, `README.en.md`, `LICENSE` (MIT), `NOTICE` (Alfa Slab One e Courier Prime OFL, Lucide ISC), `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `.github/ISSUE_TEMPLATE/**`, `.github/pull_request_template.md`, `.github/workflows/ci.yml` (estilo, análise e testes em SQLite, PostgreSQL 18 e MySQL 8.4, com a corrida nos dois últimos, e teste de navegador), `.github/workflows/pages.yml` (`upload-pages-artifact` e `deploy-pages` em jobs separados, com `needs`); `site/**` (HTML e CSS sem build, fontes e imagens dentro); `tools/midia/gravar.mjs`, `site/midia/**`; `docs/primeiras-tarefas.md`; `docs/roteiro-do-dono.md` (celular de verdade na rede local, MySQL, publicação); `tools/conferir-publicacao.sh`; `tests/e2e/site.spec.ts`. `E2E_PORT=4363` e a página na 4367.
- **Resultado:** quem nunca viu o projeto segue o README e usa a comanda. O README diz logo no início: o pagamento é simulado e a v1 em produção só sobe com `TAPCHECK_DEMO=true`; "MySQL ainda não testado; o CI está preparado para isso", com PostgreSQL recomendado em produção até o CI passar; celular de verdade não foi testado nesta máquina. Traz também a configuração de `TRUSTED_PROXIES` para quem roda atrás de proxy. Nenhum texto diz que o CI provou alguma coisa. A página mostra, na primeira dobra, dois celulares pagando a mesma comanda e o trilho da cozinha, com prints e um vídeo gravados do produto rodando (`Page.startScreencast` do Chrome, pelo Playwright, montado com o `ffmpeg` que já existe nesta máquina, sem baixar nada; sem `ffmpeg`, ficam os quadros e isso é registrado), e não mostra obra. O CI roda os mesmos scripts usados aqui.
- **Prova:** `PESADO composer check && E2E_PORT=4363 TELA node tools/midia/gravar.mjs && E2E_PORT=4363 APP npm run e2e -- site && sh tools/conferir-publicacao.sh` (`site/midia/mesa.mp4` com mais de 20 s e os prints em 375, 768 e 1440 px; arquivos obrigatórios presentes; nenhum caminho pessoal em arquivo versionado; nenhuma frase "provado no CI"; os fluxos do CI só chamam scripts que existem; `site/` sem link quebrado e sem rolagem horizontal em 375 e 1440 px).
- **Critérios:** 34 (README), 35 (CI preparado), 36, 37.

### T8: testes de ponta a ponta e QA

- **Papel, modelo, effort:** qa, opus, high. **Depende de:** T7.
- **Arquivos:** `tests/e2e/{jornada,seguranca,acessibilidade,qr}.spec.ts`; `tests/Feature/{Security,Invariants}/**`; `docs/checklist-de-teste.html`; `docs/validacao.md`; `docs/evidencias/**`. Não mexe em código do produto: o que quebrar fica com o teste vermelho e o passo a passo, na seção "Para a T9" de `docs/validacao.md`.
- **Resultado:** a noite inteira num teste de navegador: garçom abre a mesa, dois celulares em 375 px entram e pedem, cozinha e bar preparam, um paga os seus itens, os outros dividem por igual, a comanda fecha e o caixa faz o fechamento. Ataques: aparelho de outra mesa, identificador trocado no corpo do Livewire (inclusive Bar agindo na Cozinha), rota da equipe sem papel, preço e valor adulterados, aviso forjado, HTML no apelido e na observação, fórmula no apelido indo para o CSV, força bruta no código, e oito entradas certas do mesmo endereço. Invariantes depois de uma carga aleatória com semente fixa, pelos serviços, com estorno, cancelamento de item e aprovação tardia no meio: pago igual às unidades em toda comanda fechada, pagamento vivo cobrindo o que cobrou, `refunding` de aprovação tardia sem cobrir nada, partes somando o que dividem e nenhuma zero, fechamento batendo. O QR da folha lido de volta pelo `BarcodeDetector` do Chrome dá o endereço da mesa; o `qr.spec` se pula sozinho, com o motivo escrito, quando o detector não existe (o caso esperado no Linux do CI), e `docs/validacao.md` registra que a leitura foi provada no macOS. Teclado, foco e `prefers-reduced-motion` nas telas principais. Nenhuma violação de CSP em nenhuma tela. Depois, clone limpo numa pasta temporária, instalação só pelo README na porta 4366 e os 37 critérios conferidos um a um.
- **Prova:** `PESADO composer check`, `PESADO composer corrida`, `PESADO composer corrida:pg` e `APP npm run e2e` executados, com a saída guardada; `docs/validacao.md` com os 37 critérios marcados como passou, falhou ou não testado, cada um com comando e evidência; as partes de MySQL dos critérios 14 e 35 marcadas como não testadas; a seção "Para a T9" com cada falha, o teste que a mostra e os arquivos envolvidos. Esta tarefa termina mesmo com teste vermelho, desde que a falha esteja escrita.
- **Critérios:** confere os 37.

### T9: conserto e nova conferência

- **Papel, modelo, effort:** staff, opus, high. **Depende de:** T8.
- **Arquivos:** qualquer um, inclusive os congelados, porque roda sozinha. Cada conserto é um commit pequeno com o teste que pegou a falha.
- **Resultado:** tudo o que a T8 deixou em "Para a T9" está consertado ou, se não tem conserto nesta máquina, escrito como limite conhecido no README e como não testado em `docs/validacao.md`, com o motivo. Se alguma tela mudou, os prints e o vídeo são gravados de novo com `tools/midia/gravar.mjs`. Depois dos consertos, a conferência é refeita do zero: clone limpo novo na 4366, os quatro comandos e os critérios que falharam, um a um. `docs/validacao.md` ganha a seção "Segunda rodada", com comando e saída. Sem falha na T8, esta tarefa só repete a prova e registra.
- **Prova:** `PESADO composer check && PESADO composer corrida && PESADO composer corrida:pg && APP npm run e2e` passam; `docs/validacao.md` sem nenhum critério em "falhou" (cada um passou ou está como não testado, com motivo e com a mesma frase no README); `sh tools/conferir-publicacao.sh` passa; nenhum servidor, navegador ou PostgreSQL aberto e nenhum temporário deixado.
- **Critérios:** todos.

## Cenários que o pedido não cita e o plano cobre

| Cenário | Onde |
|---|---|
| `lockForUpdate()` não trava no SQLite e o teste local passaria sem provar nada | T1, `SessionLock` e contraprova |
| Teste de corrida dentro de transação ou em `:memory:` não disputa nada | T1, banco em arquivo e PostgreSQL |
| `CHECK` não existe no construtor de esquema, e o SQLite não aceita depois | T1, restrição ou gatilho por banco |
| Toque duplo ou duas abas em "Enviar pedido" e em "Pagar" | T1, `client_token` único |
| Dois garçons abrem a mesma mesa | T1, `open_table_id` único |
| Alguém fotografa o QR e pede de casa | T1, comanda aberta pelo salão e código |
| Força bruta no código de 4 dígitos, e bloqueio usado para atrapalhar a mesa | T1 e T5, bloqueio por comanda com novo código pelo garçom |
| Pedido com um item esgotado entre vários | T1, não cria nada e diz qual |
| Livewire padrão exige `unsafe-eval` na CSP | T1, `csp_safe` e teste de console |
| Servidor embutido do PHP atende um pedido por vez | T1, `PHP_CLI_SERVER_WORKERS=4` e aviso entregue por dentro |
| Alguém pede sobremesa enquanto outro paga tudo | T3 e T4, a comanda não fecha |
| A conta muda entre a tela e o toque em pagar | T3 e T4, valor recalculado e aviso |
| Dois aparelhos marcam o mesmo item | T3 e T4, reivindicação condicional |
| Por igual e por item na mesma mesa | T3, a divisão é uma foto das unidades livres |
| Centavo que sobra na divisão | T3, `EqualSplit` |
| Pix vencido aqui e pago lá no último segundo | T3, cancela no provedor antes de soltar |
| Provedor cobra e a resposta se perde | T3, referência |
| Provedor aprova depois de cancelar | T3, estorno automático |
| Aviso perdido e agendador parado | T3, a tela e a abertura da conta também releem |
| Caixa recebe em dinheiro o item que o cliente está pagando no Pix | T3 e T6, mesmo caminho e mesma trava |
| Cancelar item já pago ou dentro de divisão | T3 e T6, recusa ou recalcula |
| Pessoa paga a parte errada | T6, estorno pelo caixa |
| Mesa vai embora sem consumir | T5, fechar à mão |
| HTML no apelido aparecendo na tela da cozinha | T2, T5 e T8, escape e CSP |
| Cookie apagado no meio da refeição | T2, entra de novo com o código |
| Dois caixas fechando o dia | T3 e T6, um fechamento só |
| Tarefas paralelas rodando build e teste de navegador | regras globais, `vez tapcheck 1` e `E2E_PORT` |
| Três `composer check` ao mesmo tempo na mesma pasta | regras globais, `:memory:` no `.env.testing` e arquivo próprio para corrida e e2e |
| A consulta periódica regrava a sessão e ressuscita o carrinho e o token já enviados | T1, carrinho em `cart_lines`, token no componente, aparelho em cookie, `request_hash` |
| Oito amigos entram no mesmo minuto pelo Wi-Fi da casa | T1, o limite conta só erros, por comanda e endereço |
| Estorno disputando com a aprovação do último pagamento, e provedor fora do ar no estorno | T1 (esquema) e T3, estado `refunding` |
| Aprovação tardia com a comanda já fechada | T3, `runEvenIfClosed` e conciliação |
| Garçom cancela o último item em aberto e a comanda ficaria aberta com saldo zero | T3, `closeIfSettled` na `SessionLock` |
| Item de R$ 0,00 e parte de divisão que chega a zero | T1 (`CHECK`) e T3, regras de valor zero |
| Quem iniciou o Pix ficou sem bateria | T3 e T6, o caixa cancela pelo mesmo caminho |
| Alguém instala o simulado num bar de verdade | T1, recusa em produção sem `TAPCHECK_DEMO=true` |
| Bar marca "pronto" numa linha da Cozinha pelo Livewire | T1 e T5, estação no `WHERE` |
| Apelido `=1+1` no CSV do caixa | T6, apóstrofo na frente |
| Chrome do CI sem `BarcodeDetector` | T8, o `qr.spec` se pula com motivo |
| README afirmando prova de MySQL que não existe | T7, "ainda não testado" |
| Critério que falha no QA e não tem dono | T9, conserto e nova conferência |

## Checklist final

- [ ] `composer check`, `composer corrida`, `composer corrida:pg` e `npm run e2e` passam aqui
- [ ] Nenhum cenário termina com pago maior que o total, comanda fechada com item sem pagamento ou item preso em pagamento que falhou
- [ ] Nenhum aparelho pede ou paga fora da própria comanda
- [ ] Nenhuma violação de CSP no console; `script-src` sem `unsafe-eval` nem `unsafe-inline`
- [ ] Os 37 critérios estão em `docs/validacao.md` com evidência
- [ ] Cliente, estação, salão, caixa e fechamento olhados em 375, 768 e 1440 px
- [ ] Nenhum `float` no dinheiro, nenhum valor aceito do navegador
- [ ] Faixa de pagamento simulado em toda tela de pagamento e no recibo
- [ ] Nenhuma chave, e-mail ou caminho pessoal no repositório
- [ ] README diz o que é simulado, que o MySQL ainda não foi testado e que celular de verdade não foi testado
- [ ] Nenhum carrinho, token ou aparelho na sessão do Laravel; token repetido com conteúdo diferente é recusado
- [ ] Nenhum estorno sem passar por `refunding`; nenhum pagamento "aprovado" com dinheiro devolvido
- [ ] Provedor simulado não sobe em produção sem `TAPCHECK_DEMO=true`
- [ ] `docs/validacao.md` sem critério em "falhou" depois da segunda rodada
- [ ] `site/` com prints e vídeo do produto real
- [ ] Nenhum servidor, navegador ou PostgreSQL deixado aberto; temporários apagados
