# tapcheck: plano de implementação

> Para quem executa: tarefa por tarefa, com teste primeiro. Leia antes `../programa/pedidos/tapcheck.md`, `docs/objetivo.md` e `docs/arquitetura.md`; este plano não repete o que está lá.

**Objetivo:** a mesa lê o QR, pede, acompanha e paga pelo celular, dividindo por item ou por igual, sem cobrar duas vezes, sem deixar item de fora e sem deixar gente de fora pedir na mesa dos outros. Cozinha, bar, garçom e caixa têm cada um a sua tela.

**Stack:** PHP 8.4, Laravel 13.49.0, Livewire 4.4.13, `bacon/bacon-qr-code` 3.1.1, Tailwind 4.3.5, Vite 8.4.5, SQLite 3.54. Corrida em PostgreSQL 18.7 (`embedded-postgres` 18.7.0-beta.19, só em `tools/pg/`). CI com PostgreSQL 18 e MySQL 8.4. Teste: Pest 5.5.0, Larastan 3.16.0, Pint 1.33.0, Playwright 1.66.1 com o Chrome instalado. Fontes: Alfa Slab One e Courier Prime (`@fontsource` 5.3.1, OFL).

**Skills:** `ponytail`, `clean-code`, `clean-architecture`, `system-design`, `style-edsu`, `laravel-best-practices`. Nas telas e na página, `front-end-design-system`.

## Fluxo

T1 fio completo → (T2 identidade e cliente ∥ T3 dinheiro completo) → (T4 conta dividida no celular ∥ T5 estação e salão ∥ T6 caixa, fechamento e gerência) → (T7 testes de ponta a ponta ∥ T8 repositório, CI e página) → T9 QA

Resultado esperado: os 37 critérios de `docs/objetivo.md` com comando e saída em `docs/validacao.md`, e `site/` com prints e vídeo do produto.

## Regras globais

- Três prefixos, usados nas provas abaixo. Servidor não usa `vez`.
  - `PESADO` = `python3 ../programa/bin/vez pesado 3`: `composer install`, `composer check`, `composer corrida`, `composer corrida:pg`, `npm ci`.
  - `APP` = `python3 ../programa/bin/vez tapcheck 1 python3 ../programa/bin/vez pesado 3`: `npm run build` e `npm run e2e` (que faz o build antes). Uma vaga só para o projeto, porque esses comandos escrevem em `public/build` e sobem a aplicação do teste.
  - `TELA` = `python3 ../programa/bin/vez tapcheck 1 python3 ../programa/bin/vez tela 1`: prints e vídeo, sempre com navegador sem janela e perfil próprio em pasta temporária.
- Portas só as de `docs/arquitetura.md` (4360 a 4367), em `127.0.0.1`. O teste de navegador lê a porta de `E2E_PORT` (4362 por padrão), cria o SQLite em `storage/framework/testing/` a cada execução e não reaproveita servidor de pé. Quem sobe servidor, PostgreSQL ou navegador encerra pelo PID, em `finally` ou `trap`, mesmo quando o teste falha, e confere no fim.
- Temporários só em `mktemp -d /private/tmp/tapcheck-XXXXXX`. Apagar só pelo caminho escrito por extenso.
- Nenhuma dependência além da stack. Versões exatas; `composer.lock` e `package-lock.json` versionados.
- Dinheiro é `int` em centavos, em coluna terminada em `_cents`. Nenhum `float` no caminho do dinheiro.
- Tudo que muda dinheiro passa por `SessionLock::run`. Nenhuma chamada de rede lá dentro. `lockForUpdate()` não é garantia: no SQLite não trava. Unidade e parte só entram em pagamento por `UPDATE` condicional, conferindo as linhas afetadas.
- Teste da corrida não usa `RefreshDatabase` (a transação esconde os dados dos outros processos) nem `:memory:`: usa banco em arquivo ou PostgreSQL, com `migrate:fresh`.
- As migrações deste projeto estão autorizadas pelo dono. A T1 cria o esquema inteiro de `docs/arquitetura.md`. Tabela ou coluna fora dele: registre o motivo antes de criar.
- Estilo `style-edsu`: `declare(strict_types=1)`, classes `final`, retorno cedo, sem abreviação, `Log::channel(...)`, rota de tela com `Route::view()` e Blade intermediária, `mount()` primeiro e `render()` por último, sem `@php` na Blade, classe condicional com `@class`, código e valores do banco em inglês, tela em português.
- Testes rodam com `.env.testing`. Dado de exemplo é fictício; nenhum e-mail, nome ou caminho do dono em arquivo, print, vídeo ou commit. Caminho sempre relativo.
- Decisão tomada durante a tarefa vai em `docs/decisoes/T<n>.md` (um arquivo por tarefa, para tarefas paralelas não escreverem no mesmo).
- Commits locais, pequenos, uma linha (`feat: ...`, `fix: ...`), só com os seus arquivos (`git commit -- <arquivos>`), sem coautoria de IA, sem push.
- Simplificação consciente leva comentário `ponytail:` com o teto e a saída.
- O que não foi executado é escrito como não testado.
- Quem entrega tela roda `tools/midia/prints.mjs <grupo>`, olha as imagens em 375, 768 e 1440 px, corrige e guarda em `docs/evidencias/design/`.

## Quem mexe em quê nas tarefas paralelas

| Grupo | Tarefa | Arquivos |
|---|---|---|
| T2 ∥ T3 | T2 | `resources/**`, `public/**`, `vite.config.js`, `app/Livewire/**`, `app/Services/Menu/**`, `tools/midia/**`, `docs/design/**`, `tests/Feature/Guest/**`, `tests/e2e/cliente.spec.ts` |
| | T3 | `app/Domain/**`, `app/Services/{Tables,Orders,Kitchen,Bill,Payments,Closing}/**`, `app/Gateways/**`, `app/Console/Commands/Reconcile.php`, `routes/console.php`, `config/**`, `tests/{Unit,Corrida}/**`, `tests/Feature/{Bill,Payments,Closing,Orders,Tables}/**`. Não roda build nem teste de navegador |
| T4 ∥ T5 ∥ T6 | T4 | `app/Livewire/Guest/{Bill,Pay}.php` e as views delas, `resources/css/guest.css`, `resources/js/guest/**`, `routes/mesa.php`, `resources/views/design-system/guest.blade.php`, `tools/midia/grupos/conta.json`, `tests/Feature/Guest/{Bill,Pay}/**`, `tests/e2e/conta.spec.ts`. `E2E_PORT=4363` |
| | T5 | `app/Livewire/{Station,Floor}/**` e as views, `resources/css/{station,floor}.css`, `resources/js/station/**`, `routes/{estacao,salao}.php`, `resources/views/design-system/{station,floor}.blade.php`, `tools/midia/grupos/salao.json`, `tests/Feature/{Station,Floor}/**`, `tests/e2e/salao.spec.ts`. `E2E_PORT=4364` |
| | T6 | `app/Livewire/{Cashier,Manage}/**` e as views, `resources/css/{cashier,manage}.css`, `routes/{caixa,gerencia}.php`, `app/Http/Controllers/ClosingExportController.php`, `app/Console/Commands/Demo.php`, `resources/views/design-system/cashier.blade.php`, `tools/midia/grupos/caixa.json`, `tests/Feature/{Cashier,Manage}/**`, `tests/e2e/caixa.spec.ts`. `E2E_PORT=4365` |
| T7 ∥ T8 | T7 | `tests/**` menos `tests/e2e/site.spec.ts`, `docs/checklist-de-teste.html` e correções em `app/**`. Porta 4362 |
| | T8 | `site/**`, `README.md`, `README.en.md`, `LICENSE`, `NOTICE`, arquivos de comunidade, `.github/**`, `docs/primeiras-tarefas.md`, `docs/roteiro-do-dono.md`, `tools/conferir-publicacao.sh`, `tests/e2e/site.spec.ts`. `E2E_PORT=4363` e a página na 4367 |

Congelados depois da T1: `app/Http/**` (menos o controlador de exportação da T6), `tests/e2e/support/**`, `playwright.config.ts`, `database/**`, `lang/**`. Congelados depois da T2: `resources/css/app.css` (tokens), `resources/views/components/**`, `vite.config.js` (a T2 já lista todas as entradas de CSS e JS das tarefas seguintes, com os arquivos vazios), `tools/midia/prints.mjs`. Faltou componente: crie no espaço da sua tarefa e registre.

A T3 mantém as assinaturas públicas que as telas da T1 chamam; parâmetro novo entra opcional, e quem liga na tela são a T4, a T5 e a T6. Em tarefa paralela, falha de estilo, análise ou teste em arquivo de outra não é sua: confira com `git status` e rode a prova de novo no fim.

## Tarefas

### T1: fio completo, do QR ao recibo pago

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** nada.
- **Arquivos:** projeto Laravel (criado numa pasta temporária e trazido para cá, preservando `docs/` e `.git`); `.env.example`, `.env.testing`; `config/tapcheck.php`, `config/database.php` (SQLite com WAL, `busy_timeout` e `transaction_mode` IMMEDIATE), `config/livewire.php` (`csp_safe` ligado, componente em classe), `config/logging.php` (canais `pagamentos` e `salao`); todas as migrações de `docs/arquitetura.md`, com os `CHECK` nos três bancos; `app/Domain/**`; `app/Services/{Tables/SessionLock,Tables/TableSessionService,Orders/OrderService,Kitchen/KitchenService,Bill/BillService,Payments/PaymentService,Menu/MenuService}.php`; `app/Gateways/Payments/**` (interface completa; `FakeGateway` com criar, ler, buscar por referência, cancelar, estornar e aviso assinado); `app/Http/**` (aviso, CSP com nonce, aparelho na comanda, papel da equipe); `app/Console/Commands/{CreateManager,Demo}.php`; `app/Livewire/{Auth/Login,Guest/{Entry,Menu,Tab,Bill,Pay,Receipt},Station/Board,Floor/Tables,Simulator/Pix}.php` com telas simples; `routes/{web,mesa,estacao,salao,caixa,gerencia,pagamentos}.php` (as que ainda não têm tela ficam só com os middlewares); `database/seeders/DemoSeeder.php` (2 estações, 5 categorias, 24 itens com opções, 12 mesas, 5 pessoas da equipe, tudo fictício); `lang/pt_BR/validation.php`; `tools/pg/**`; `composer.json` com `check`, `corrida` e `corrida:pg`; `package.json` com `e2e`; `playwright.config.ts`, `tests/e2e/support/test.ts` (qualquer violação de CSP ou erro de script derruba o teste), `tests/e2e/fio.spec.ts`; `tests/{Unit,Feature,Corrida}/**`; `phpunit.xml`, `phpunit.corrida.xml`, `phpstan.neon`, `pint.json`.
- **Resultado:** numa instalação nova, o garçom entra, abre a mesa 1 e vê o código. Dois navegadores abrem o endereço do QR, entram com o código e pedem: um item de cozinha com opções e um de bar. Cada estação vê as suas linhas, marca "preparando" e "pronto". O garçom marca "entregue". Um dos aparelhos paga tudo com o Pix simulado, aprovado no simulador; a comanda fecha sozinha, o recibo mostra "PAGO" e a mesa volta a livre. Toda mudança de dinheiro já passa pela `SessionLock`, o aviso é assinado e relido no provedor, e as telas rodam sob a CSP.
- **Testes que não podem faltar:** 40 processos pedindo, pagando tudo, repetindo aviso e fechando a mesma comanda, com os invariantes do critério 14; contraprova com ler-e-gravar; dois processos abrindo a mesma mesa (uma comanda); `client_token` repetido em pedido e em pagamento; preço adulterado, opção de outro item, grupo obrigatório vazio, item esgotado; código errado 8 vezes bloqueia; aparelho da mesa A agindo na mesa B; assinatura errada e vencida; aviso repetido; cada `CHECK` violado; coluna de dinheiro só inteira e nenhum `float` em `app/Domain` e `app/Services`; o e2e `fio`, com dois contextos, falha com qualquer violação de CSP.
- **Prova:** `PESADO composer check && PESADO composer corrida && PESADO composer corrida:pg && APP npm run e2e -- fio`
- **Critérios:** 2, 3, 4, 6, 10, 17, 21, 25 (abrir a mesa), 31 (CSP), e o esqueleto de 1, 5, 7, 8, 9, 14, 22 e 23.

### T2: identidade e telas do cliente

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T1.
- **Arquivos:** `resources/css/app.css` (tokens em `@theme`) e os CSS por área (`guest`, `station`, `floor`, `cashier`, `manage`; só o `guest` com conteúdo); `vite.config.js` com todas as entradas; `public/fonts/` (Alfa Slab One e Courier Prime em WOFF2, com `OFL.txt`); `resources/views/components/{ui,icon,layouts}/**` (folha, linha de comanda, carimbo, picote, faixa de simulado, campo, botão, aviso; moldura do cliente, da equipe e da estação); rota e views de `/design-system` (só local), com uma seção por área em arquivo próprio; `docs/design/referencias.md`; `app/Livewire/Guest/{Entry,Menu,Tab,Bill,Pay,Receipt}.php` e as views; `app/Livewire/Auth/Login.php` e a view; `app/Services/Menu/MenuService.php`; `resources/js/**`; `tools/midia/prints.mjs` e `tools/midia/grupos/cliente.json`; `tests/Feature/Guest/**`, `tests/e2e/cliente.spec.ts`; `docs/evidencias/design/**`.
- **Resultado:** o celular do cliente vira o bloco de comanda de `docs/arquitetura.md`. Entrada com código e apelido; cardápio tipográfico por categoria, com esgotado carimbado; folha de opções com mínimo e máximo visíveis e preço somando; carrinho com observação e quantidade; envio com retorno claro; comanda com cada linha datilografada e o carimbo da situação batendo quando muda; conta e pagamento de "tudo" já na identidade; recibo com "PAGO" e picote; faixa de simulado. Todos os estados: sem comanda aberta, código errado e bloqueado, cardápio vazio, enviando, sem conexão, erro de validação por linha, nome e observação longos, comanda com 40 linhas. Sem JavaScript, o cardápio continua legível.
- **Prova:** `PESADO composer check && APP npm run e2e -- cliente && TELA node tools/midia/prints.mjs cliente`, mais os prints olhados um a um e guardados em `docs/evidencias/design/`: entrada, cardápio, opções, carrinho, comanda, pagamento e recibo em 375, 768 e 1440 px, e `/design-system` inteiro.
- **Critérios:** 1, 5 e 7 (tela), 8, 9, 32 (cliente), 33.

### T3: dinheiro completo

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** T1.
- **Arquivos:** os da T3 na tabela de paralelas. Em especial `app/Domain/{EqualSplit,BillSummary}.php`; `app/Services/Bill/BillService.php` (o que dá para pagar, dividir, desfazer); `app/Services/Payments/PaymentService.php` (iniciar por itens, por parte e por tudo; dinheiro e maquininha já aprovados; cancelar; vencer; estornar; conciliar); `app/Services/Orders/OrderService.php` (cancelar item); `app/Services/Tables/TableSessionService.php` (fechar à mão, gerar outro código, remover aparelho); `app/Services/Closing/DayClosingService.php`; `FakeGateway` com os modos "cobra e derruba a resposta" e "aprova depois de cancelado"; `app/Console/Commands/Reconcile.php` e o agendamento.
- **Resultado:** os serviços cobrem o modelo da conta inteiro. Pagar por item; dividir as unidades livres em N partes e pagar parte; "tudo que falta" com unidades e partes juntas; desfazer divisão sem parte reivindicada; recebimento no caixa pelo mesmo caminho; cancelamento pelo cliente e vencimento que só soltam depois de o provedor confirmar; cobrança de resposta perdida achada pela referência; aprovação fora de hora estornada sozinha; estorno pelo caixa devolvendo o que o pagamento cobria; cancelar item nos quatro casos (livre, em pagamento, pago, dentro de divisão com as partes recalculadas); fechar comanda sem saldo; fechamento do dia com totais por meio e dados do CSV. Não toca em tela.
- **Testes que não podem faltar:**
  - 40 processos na mesma unidade e na mesma parte; a corrida completa do critério 14 com pedido, divisão, itens, partes, recusa, aviso repetido, cancelamento de item, estorno e fechamento; a contraprova;
  - propriedade do `EqualSplit` para valores de 2 a 100.000 centavos e N de 2 a 20: soma exata e diferença máxima de 1 centavo;
  - pedido que entra enquanto um "tudo" está pendente: aprovado, a comanda continua aberta com o item novo em falta;
  - "a conta mudou": o valor recalculado difere do que a tela mandou e nenhum pagamento nasce;
  - provedor fora do ar ao vencer: nada é solto; ao voltar, cancela lá e solta aqui;
  - "cobra e derruba a resposta": uma cobrança só no provedor, achada pela referência; "aprova depois de cancelado": estorno automático, pago nunca maior que o total;
  - cancelar item dentro de divisão: a soma das partes continua igual à soma das unidades cobertas; com as partes em aberto insuficientes, o cancelamento é recusado;
  - fechamento do dia: recusa com comanda aberta e com pagamento pendente; total por meio igual à soma dos aprovados e à soma dos totais das comandas; dois processos fechando geram um fechamento.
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
- **Testes que não podem faltar:** duas telas da estação tocando "Pronto" no mesmo tíquete; pedido misto dividido entre cozinha e bar; esgotado marcado na estação aparece no cardápio; dois garçons abrindo a mesma mesa; aparelho removido não pede mais.
- **Prova:** `PESADO composer check && E2E_PORT=4364 APP npm run e2e -- salao && E2E_PORT=4364 TELA node tools/midia/prints.mjs salao`
- **Critérios:** 22, 23, 24, 25, 32 (estação e salão).

### T6: caixa, fechamento do dia e gerência

- **Papel, modelo, effort:** dev-back, sonnet, high. **Depende de:** T2, T3.
- **Arquivos:** os da T6 na tabela de paralelas.
- **Resultado:** o caixa, em via rosa, lista as comandas abertas com total, pago e falta; abre a comanda; recebe em dinheiro ou maquininha (tudo, itens ou parte); estorna; cancela item; confere pagamento pendente na hora; fecha comanda sem saldo. O fechamento do dia mostra o que impede, gera a fita com totais por meio, estornos, comandas, itens vendidos e cancelados, e exporta CSV. A gerência cuida de cardápio (categoria, item, grupo de opções, opção, estação, arquivar), mesas (criar, arquivar, trocar QR, folha de QR para imprimir), estações e equipe (criar, papel, redefinir senha, desativar). `tapcheck:demo --movimento` gera uma noite de exemplo pelos serviços reais, com semente fixa, para prints e para a página. Toda rota com `can:`.
- **Testes que não podem faltar:** matriz de todas as rotas da equipe por papel e por cliente; recebimento no caixa disputando com Pix do cliente na mesma unidade; fita do fechamento batendo com a soma dos pagamentos; CSV com uma linha por pagamento e valores em centavos e em reais; QR trocado deixa o antigo sem efeito; item arquivado some do cardápio e continua nas comandas antigas.
- **Prova:** `PESADO composer check && E2E_PORT=4365 APP npm run e2e -- caixa && E2E_PORT=4365 TELA node tools/midia/prints.mjs caixa`
- **Critérios:** 26, 27 (tela), 28, 29, 30, 32 (caixa e fechamento).

### T7: testes de ponta a ponta, segurança e invariantes

- **Papel, modelo, effort:** tester, sonnet, high. **Depende de:** T4, T5, T6.
- **Arquivos:** `tests/e2e/{jornada,seguranca,acessibilidade,qr}.spec.ts`; `tests/Feature/{Security,Invariants}/**`; `docs/checklist-de-teste.html`; correções em `app/**` para o que os testes acharem, cada uma com o teste que a pegou.
- **Resultado:** a noite inteira num teste de navegador: garçom abre a mesa, dois celulares em 375 px entram e pedem, cozinha e bar preparam, um paga os seus itens, os outros dividem por igual, a comanda fecha e o caixa faz o fechamento. Ataques: aparelho de outra mesa, identificador trocado no corpo do Livewire, rota da equipe sem papel, preço e valor adulterados, aviso forjado, HTML no apelido e na observação, força bruta no código. Invariantes depois de uma carga aleatória com semente fixa, pelos serviços: pago igual às unidades em toda comanda fechada, pagamento vivo cobrindo o que cobrou, partes somando o que dividem, fechamento batendo. O QR da folha lido de volta pelo `BarcodeDetector` do Chrome dá o endereço da mesa; se o Chrome sem janela não tiver o detector, fica escrito como não testado. Teclado, foco e `prefers-reduced-motion` nas telas principais. Nenhuma violação de CSP em nenhuma tela.
- **Prova:** `PESADO composer check && PESADO composer corrida && PESADO composer corrida:pg && APP npm run e2e`
- **Critérios:** confere de novo 3, 4, 5, 13 a 21, 29 (QR), 30, 31 e 32 (teclado e movimento).

### T8: repositório, CI e página

- **Papel, modelo, effort:** dev-front, sonnet, medium. **Depende de:** T4, T5, T6.
- **Arquivos:** `README.md`, `README.en.md`, `LICENSE` (MIT), `NOTICE` (Alfa Slab One e Courier Prime OFL, Lucide ISC), `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `.github/ISSUE_TEMPLATE/**`, `.github/pull_request_template.md`, `.github/workflows/ci.yml` (estilo, análise e testes em SQLite, PostgreSQL 18 e MySQL 8.4, com a corrida nos dois últimos, e teste de navegador), `.github/workflows/pages.yml` (`upload-pages-artifact` e `deploy-pages` em jobs separados, com `needs`); `site/**` (HTML e CSS sem build, fontes e imagens dentro); `docs/primeiras-tarefas.md`; `docs/roteiro-do-dono.md` (celular de verdade na rede local, MySQL, publicação); `tools/conferir-publicacao.sh`; `tests/e2e/site.spec.ts`.
- **Resultado:** quem nunca viu o projeto segue o README e usa a comanda. O README diz logo no início que o pagamento é simulado, que o MySQL só foi provado no CI e que celular de verdade não foi testado nesta máquina. A página mostra, na primeira dobra, dois celulares pagando a mesma comanda e o trilho da cozinha, com imagens do produto, e não mostra obra. O CI roda os mesmos scripts usados aqui.
- **Prova:** `PESADO composer check && E2E_PORT=4363 APP npm run e2e -- site && sh tools/conferir-publicacao.sh` (arquivos obrigatórios presentes, nenhum caminho pessoal em arquivo versionado, os fluxos do CI só chamam scripts que existem, `site/` sem link quebrado e sem rolagem horizontal em 375 e 1440 px).
- **Critérios:** 34 (README), 35 (CI), 36, 37 (página).

### T9: QA com prints e vídeo reais

- **Papel, modelo, effort:** qa, opus, medium. **Depende de:** T7, T8.
- **Arquivos:** `docs/validacao.md`, `docs/evidencias/**`, `site/midia/**`, `tools/midia/gravar.mjs`. O vídeo sai do `Page.startScreencast` do Chrome, pelo Playwright, e é montado com o `ffmpeg` que já existe nesta máquina, sem baixar nada. Sem `ffmpeg`, ficam os quadros e isso é registrado.
- **Resultado:** clone limpo numa pasta temporária, instalação só pelo README na porta 4366, os 37 critérios conferidos um a um com comando e saída. Prints novos em 375, 768 e 1440 px e um vídeo com dois celulares pagando a mesma comanda e o trilho da cozinha, gravados do produto rodando e colocados em `site/`. O que falhar ou não puder ser testado aqui fica escrito como está. Não conserta código.
- **Prova:** `docs/validacao.md` com os 37 critérios marcados como passou, falhou ou não testado, cada um com evidência; `TELA node tools/midia/gravar.mjs` gera `site/midia/mesa.mp4` com mais de 20 s e os prints; `E2E_PORT=4363 APP npm run e2e -- site` passa com a mídia nova.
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
| HTML no apelido aparecendo na tela da cozinha | T2, T5 e T7, escape e CSP |
| Cookie apagado no meio da refeição | T2, entra de novo com o código |
| Dois caixas fechando o dia | T3 e T6, um fechamento só |
| Tarefas paralelas rodando build e teste de navegador | regras globais, `vez tapcheck 1` e `E2E_PORT` |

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
- [ ] README diz o que é simulado, o que só o CI prova (MySQL) e o que não foi testado (celular de verdade)
- [ ] `site/` com prints e vídeo do produto real
- [ ] Nenhum servidor, navegador ou PostgreSQL deixado aberto; temporários apagados
