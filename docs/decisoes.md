# seatpay: decisões

As decisões de arquitetura, com alternativa e motivo, estão em `docs/arquitetura.md`. Aqui fica o que foi decidido sem perguntar, o que cada revisão do plano mudou e o que foi recusado, com motivo. Cada tarefa escreve no próprio arquivo, `docs/decisions/T<n>.md`.

## Planejamento (23 e 24/12/2026)

- **Regras da `style-edsu` que pedem pergunta antes.** Migrações: autorizadas pelo dono no pedido ("migrations próprias do projeto novo são permitidas"). Commits: locais, na `main`, sem push, como manda o programa. Testes unitários: fazem parte da prova exigida. Regra de negócio: as de `docs/objetivo.md` valem como decididas; fora delas, registrar no arquivo da tarefa.
- **Casa de exemplo fictícia**, um boteco com cozinha e bar. O seed da T1 é pequeno (2 estações, 2 categorias, 6 itens, 3 mesas, 5 pessoas). A casa inteira (2 estações, 5 categorias, 24 itens, 12 mesas e 5 pessoas da equipe, com e-mail `@seatpay.test`) vem do `seatpay:demo`, na T7, que escolhe o nome e confere que não é marca conhecida.
- **Taxa de serviço fica fora da v1.** O pedido não cita, e ela muda a conta de cada forma de dividir. O modelo já comporta: entra por unidade.
- **Sem dividir um item entre pessoas.** Quem racha a pizza usa a divisão por igual.
- **A comanda fecha sozinha quando zera** (decisão 7 da arquitetura). Quem quiser pedir mais chama o garçom.
- **Item pedido depois de uma divisão por igual fica fora dela.** A tela mostra "itens novos, fora da divisão". Recalcular as partes já pagas não existe.
- **Só o gerente, o garçom e o caixa cancelam item.** O cliente pede ao garçom. Evita a corrida entre "cancelar" no celular e "começar" na cozinha.
- **Estorno é sempre do pagamento inteiro.** O do caixa exige a comanda aberta e passa pelo estado `refunding`. O automático, da aprovação tardia, funciona também com a comanda fechada e não mexe em item.
- **Código da mesa: 4 dígitos, 8 erros seguidos bloqueiam, 5 erros por minuto por comanda e endereço recebem 429.** Código certo não consome o limite; estourado, aquela comanda naquele endereço recebe 429 até o minuto virar. Pix simulado vence em 10 minutos. Comanda atrasada na cozinha depois de 12 minutos. Tudo em `config/seatpay.php`.
- **Todo item tem preço maior que zero na v1.** Item de R$ 0,00 entra com a cortesia, fora da v1.
- **O caixa cancela Pix pendente de cliente**, pelo mesmo caminho do cliente. Não é "forçar cancelamento": passa pelo provedor e espera a confirmação.
- **Produção só em modo de demonstração**, com `SEATPAY_DEMO=true`, enquanto o único provedor for o simulado.
- **Dois temas, claro e escuro, como a ficha de design manda**, pelo sistema do aparelho, sem botão (decisão 19 da arquitetura).
- **Só pt-BR** na tela.
- **Vídeo sem baixar nada:** o `recordVideo` do Playwright mais o `ffmpeg` do sistema, num spec do Playwright.

## Conferido e não conferido

- Conferido por execução em 23/12/2026: a trava da comanda e a reivindicação condicional com 40 processos em SQLite 3.54 e PostgreSQL 18.7, e a contraprova. Ver `docs/prototype/README.md`.
- Conferido nos registros (Packagist e npm) em 23 e 24/12/2026: Laravel 13.49.0, Livewire 4.4.13, Pest 5.5.0, Larastan 3.16.0, Pint 1.33.0, Tailwind 4.3.5, Vite 8.4.5, `laravel-vite-plugin` 3.2.2, Playwright 1.66.1, `@axe-core/playwright` 4.14.1 (MPL-2.0), `lucide-static` 1.96.0 (ISC), `@embedded-postgres/darwin-arm64` 18.7.0-beta.19 (MIT, só `darwin` e `arm64`), `@fontsource/alfa-slab-one` e `@fontsource/courier-prime` 5.3.1 (OFL-1.1).
- Conferido por leitura do código instalado em outro projeto desta máquina: `transaction_mode` no SQLite do Laravel 13.49.0, `csp_safe` e a consulta periódica na versão CSP do Livewire 4.4.13, `PHP_CLI_SERVER_WORKERS` no `artisan serve`, e `Illuminate\Session\Store::save()`, que grava todos os atributos da sessão no fim da requisição sem comparar com o que leu (base da decisão 16).
- Conferido por leitura em 24/12/2026: a pasta de navegadores desta máquina tem `chromium-1260`, `firefox-1589`, `webkit-2413` e `ffmpeg-1013`; há `ffmpeg` 8.1 e PHP 8.4 no sistema; o `playwright.config.ts` do `rentclause` aponta o `HOME` do Firefox para dentro do projeto; o programa roda no máximo duas tarefas ao mesmo tempo e tem, depois das tarefas, uma fase de validação com aceite, revisão final e correção; a ficha `seatpay` do `DESIGN.md` (linha da tabela, telas de produto, ficha, regras comuns e regra de prova).
- Conferido por execução em 23/12/2026, só no Chrome instalado: `BarcodeDetector` existe e lista `qr_code`.
- Não conferido:
  - MySQL: a premissa é que o `UPDATE` como primeira instrução dá leitura atual no InnoDB em `REPEATABLE READ`, que ele recusa `CHECK` em coluna de chave estrangeira com ação referencial (vem da documentação) e que o fechamento do dia, sem leitura antes da marcação, confere com dado atual. O CI prova ou derruba, e ele não roda sem push.
  - `initdb` e `pg_ctl` chamados direto pelo PHP (a T3 prova primeiro).
  - O fechamento do dia em corrida (decisão 13): desenhado por raciocínio sobre as travas de linha, ainda não executado. A T3 prova em SQLite e em PostgreSQL.
  - A marcação de dono por toque, o cancelamento de item dentro de divisão e o estorno em duas etapas: só no papel até a T3.
  - `BarcodeDetector` no Chromium do Playwright e no Linux do CI.
  - Que as revisões de navegador da pasta são as que o Playwright 1.66.1 pede: aqui só foi vista a lista da pasta; o `turnswap` conferiu contra o `browsers.json`. A T1 descobre ao rodar e, se faltar, para e registra.
  - `@theme inline` do Tailwind 4.3.5 lendo as variáveis de `tokens.css`: vem da documentação. Se não servir, a T2 repete os tokens no `@theme` e registra; `tokens.css` continua sendo a fonte e o que a página copia.
  - As fontes na tela, com os acentos do português, e o contraste medido pelo axe. Nenhuma tela foi aberta: os acréscimos à ficha são desenho em texto até a T2.
  - Celular de verdade.

## Crítica do próprio plano

O que foi posto em dúvida antes de fechar, e como ficou.

- **"Um contador de saldo com `UPDATE` condicional não bastava?"** Basta para um número. Não basta para a divisão por igual e para o fechamento, que leem várias linhas. A primeira versão do desenho tinha pagamento de valor solto sobre o saldo; foi trocada pela foto das unidades porque, depois de alguém pagar "um terço", quem pagasse o próprio canhoto veria itens pagos como livres.
- **"Uma linha por unidade não incha?"** Uma mesa de 8 pessoas numa noite longa dá umas 150 linhas. Limite de 20 por linha e 50 por pedido.
- **"Consulta periódica aguenta?"** 30 mesas com 4 aparelhos consultando a cada 4 s são 30 requisições por segundo, cada uma com poucas leituras. Serve para uma casa. O teto e a saída estão na decisão 8.
- **"Fechar sozinha não atrapalha quem quer mais uma?"** Atrapalha um pouco. Ganha-se código que morre com a conta e mesa que libera sem depender de ninguém. Se o dono preferir o contrário, é uma condição na `SessionLock` (`closeIfSettled`) e um botão no salão.
- **"Tocar no item para levar não vira bagunça?"** Pode incomodar numa mesa grande. Mas é o que a ficha desenha, o dono do item toca de volta e nenhum dinheiro anda sem o pagamento, que recalcula tudo dentro da trava. Se o dono preferir o contrário, é uma condição em `BillService::claimItem`.
- **"Tarefas paralelas não colidem?"** O risco é real. Por isso todas as rotas e as telas provisórias já nascem na T1, a T2 cria antes todas as entradas do Vite, cada tarefa tem os próprios arquivos de CSS, de página, de lista de telas e a própria seção do `/design-system`, e build e teste de navegador passam por uma vaga só.
- **"A T1 ainda está grande?"** Menor do que era: só as tabelas e os serviços do fio, sem divisão, estorno, fechamento, PostgreSQL nem limites de entrada. O que ficou nela é o que não dá para nascer depois sem retrabalho: a trava, o estado fora da sessão, a CSP e os três projetos do Playwright com o CI.
- **"A T8 não ficou grande?"** Ficou a segunda maior. O motivo e as alternativas estão em "Segunda revisão", abaixo.
- **Premissa mais frágil:** o MySQL. Se o CI derrubar, a saída é abrir a transação com `SELECT ... FOR UPDATE` na linha da comanda só naquele banco, dentro da `SessionLock`, sem mudar quem a chama.

## Primeira revisão do plano (23/12/2026)

O plano foi reprovado com 12 pontos: 3 que bloqueavam e 9 menores. Todos foram conferidos e todos procediam. Nenhum foi rejeitado por inteiro; em cinco, uma parte da correção sugerida foi trocada por outra. A tabela diz onde cada ponto está hoje, já com os números de tarefa da segunda revisão.

| Ponto | Onde ficou |
|---|---|
| 1. Sessão do Laravel perde escrita com `wire:poll` | arquitetura, "Dados" e decisão 16; critério 6; testes da T1 |
| 2. Estorno sem estado intermediário e sem caminho com a comanda fechada | arquitetura, "O modelo da conta" e decisão 17; critérios 20 e 26; migrações e testes na T3 |
| 3. Limite de 5 tentativas por endereço barra a mesa | critério 3; decisão 6; teste das oito entradas na T3; proxies confiáveis em "Portas e ambiente" e no README |
| 4. Valores zero | arquitetura, "O modelo da conta"; critérios 12, 21 e 27; `CHECK price_cents > 0` na T1; faixa do teste de propriedade na T3 |
| 5. Comanda aberta com saldo zero | `closeIfSettled` na `SessionLock` (decisões 1 e 7); critério 27; teste na T3 |
| 6. Aparelho segura a conta e o caixa não resolve | critérios 18 e 26; "Falhas"; T3 e T6 |
| 7. Simulado em produção | decisão 10; critério 33; teste na T3 |
| 8. README afirmando prova de MySQL | critérios 14 e 35; "Portas e ambiente"; T8; chave estrangeira sem ação referencial em "Dados" |
| 9. Posse de arquivos | plano, "Quem mexe em quê"; `app/Services/Manage/**` na T7; `:memory:` no `.env.testing`. A divisão entre teste, conserto e QA foi refeita na segunda revisão |
| 10. Fórmula no CSV | critério 28; "Segurança"; teste na T6 |
| 11. Estação autorizada só por papel | critério 23; "Fluxo" e "Segurança"; testes na T3 e na T5 |
| 12. `BarcodeDetector` no CI | T7: o `qr.spec` se pula com motivo, e a prova principal passou a ser a comparação do QR módulo a módulo; "O que depende de terceiros" |

### Partes da correção sugerida que foram rejeitadas

- **Ponto 1, bloqueio de sessão do Laravel na rota de atualização do Livewire.** Rejeitado. Põe em fila todas as requisições do aparelho, inclusive a consulta de 2 s do pagamento; exige cache com trava atômica; não cobre as rotas `GET`; e o defeito volta no dia em que alguém registrar uma rota sem o bloqueio. Tirar o estado da sessão resolve sem depender de configuração.
- **Ponto 1, carrinho do cliente no estado do componente Livewire.** Rejeitado para o cliente: recarregar a página, ou o celular descartar a aba, apagaria o carrinho, e duas abas teriam carrinhos diferentes. Ficou a tabela `cart_lines`. Para o garçom, que lança numa tela só, o estado do componente serve e foi o escolhido.
- **Ponto 1, além do pedido.** O revisor citou que a mesma corrida apagaria o `guest_id`, mas a correção só falava de carrinho e token. O aparelho também saiu da sessão: cookie próprio, com o SHA-256 no banco.
- **Ponto 4, "unidade de preço zero não conta como falta".** Rejeitado em favor da outra saída do próprio revisor, `price_cents > 0` na v1. Preço zero só existe como cortesia, que já estava fora da v1, e tratá-lo exigiria uma exceção em cada conta de "o que falta".
- **Ponto 9, "uma rodada de conserto depois do QA, seguida de nova conferência".** Na primeira revisão a intenção entrou com outra forma: o testador e o QA numa tarefa e o conserto na última, que conferia o próprio conserto. A segunda revisão derrubou isso, com razão (ponto 6 dela): a última tarefa agora é só QA.
- **Ponto 10, "deixar o apelido fora do CSV".** Rejeitado em favor do apóstrofo: o caixa quer saber quem pagou, e a proteção vale para todo texto de pessoa, não só para o apelido.

### Decidido na primeira revisão sem perguntar

- Estourado o limite de erros do código, até o código certo recebe 429 naquela comanda e endereço, até o minuto virar. Sem isso o limite não limitaria nada.
- `refunding` de aprovação tardia não impede a comanda de fechar (ele não segura item), mas impede o fechamento do dia, porque é dinheiro em trânsito.
- Estorno de dinheiro e de maquininha não tem etapa intermediária: não há provedor para esperar.
- `EqualSplit::parts` recusa valor menor que N. No recálculo depois de cancelar item, sobram tantas partes em aberto quantos centavos houver, no máximo as que já existiam.

## Segunda revisão do plano (24/12/2026)

O plano foi reprovado com 10 pontos: 8 que bloqueavam e 2 menores. Todos foram conferidos e todos procedem. Só uma parte de uma correção foi recusada (ponto 7), porque a conta de tarefas não fecha do jeito sugerido. As correções estão em `objetivo.md`, `arquitetura.md`, `plano.md` e `prototype/README.md`.

| Ponto | Onde ficou |
|---|---|
| 1. Nome antigo do projeto em todo o `docs/` | todos os arquivos usam `seatpay`: caminho do pedido, `config/seatpay.php`, `SEATPAY_DEMO`, cookie `seatpay_guest`, referência `seatpay-<id>`, comandos `seatpay:*`, e-mails `@seatpay.test`, temporários `/private/tmp/seatpay-XXXXXX` e a fila `vez seatpay 1`. As duas menções ao nome antigo do `hallday` sumiram junto com o que as trazia: a comparação da direção visual própria e a técnica de vídeo. A prova é uma busca pelos dois nomes antigos em `docs/`, sem resultado |
| 2. Identidade própria no lugar da ficha | arquitetura, "Direção visual": a direção e as tabelas de tokens próprias saíram, e ficou o apontamento para a ficha `seatpay` do `DESIGN.md` e a lista do que ela não cobre, sem cor, fonte, medida ou movimento novos. Decisões 18 (dono da unidade e canhoto), 19 (dois temas) e 24 (a página usa o CSS da comanda). T2 e T4 a T8 refeitas pela ficha. A decisão "sem tema escuro" saiu |
| 3. Responsividade de 320 a 1920 px em três navegadores | critério 32 reescrito; `@axe-core/playwright` na stack; decisões 20 (lista de telas) e 21; a T1 cria os três projetos no `playwright.config.ts` e o job `browser` do CI; cada tarefa de tela registra as telas dela em `tests/e2e/screens/<group>.json`, inclusive gerência, login e simulador |
| 4. Provas contra a regra de temperatura | plano, regra global "Temperatura do Mac"; provas de T1 a T9 em chamadas separadas, um spec por vez, no Chromium, com `--workers=1`; critério 35 reescrito; a matriz completa fica em `docs/validacao.md` como não testada até o push |
| 5. Código em inglês e uma linguagem | plano, regra global; arquitetura, "Linguagens". Renomeado: `composer race` e `race:pg`, `tests/Race/`, `phpunit.race.xml`, `seatpay:create-manager`, `seatpay:reconcile`, `seatpay:demo --night`, `routes/{table,station,floor,cashier,manage,payments}.php`, canal de log `seatpay`, os specs (`journey`, `guest`, `bill`, `station`, `floor`, `cashier`, `manage`, `night`, `security`, `qr`, `site`), `tests/e2e/screens/<group>.json`, `site/media/table.mp4`, `docs/evidence/`, `docs/first-tasks.md`, `docs/owner-runbook.md`, `docs/test-checklist.html`, `docs/decisions/`, `docs/prototype/`. Ferramentas em PHP: `tools/pg/race.php`, `tools/leftovers.php`, `seatpay:site` e o teste do repositório (`composer release`). Prints e vídeo são specs do Playwright. O PostgreSQL local é iniciado por PHP (decisão 22) |
| 6. A última tarefa não era de QA | plano: a T8 testa de ponta a ponta e conserta, em qualquer arquivo; a T9 é só QA, em clone limpo, por quem não escreveu o código, com os 37 critérios e os prints e o vídeo finais, sem mexer em código |
| 7. T1 grande demais, e T6 juntando caixa e gerência | T1 reduzida ao fio, com as tabelas do fio, `SessionLock`, `client_token` e uma corrida curta em SQLite. Foram para a T3: PostgreSQL local, modos de falha do provedor, limites de entrada, recusa do simulado em produção e as tabelas que o fio não usa. Decisão 23: migração nova depois da T1, com motivo, no lugar do congelamento. T6 separada: caixa e fechamento na T6, gerência com folha de QR e demonstração na T7 |
| 8. O fechamento do dia podia engolir comanda aberta | decisão 13 reescrita (marca com filtro, confere depois, soma só o que marcou); `CHECK (day_closing_id IS NULL OR status = 'closed')`; critério 28; teste de corrida e contraprova na T3; linha nova em "Falhas" |
| 9. Código do protótipo versionado | apagado. Ficou só o resumo em `docs/prototype/README.md`, sem a seção "Como repetir" |
| 10. Lucide fora da stack | `lucide-static` 1.96.0 (ISC) na stack; a T2 copia os SVG com a licença ao lado, e a T8 cita no `NOTICE` |

### Parte da correção sugerida que foi recusada

- **Ponto 7, "usando a vaga aberta pela junção de testes e conserto na T8".** A junção não abre vaga. Antes havia página (T7), testes com QA (T8) e conserto (T9). Com a correção do ponto 6 ficam testes com conserto (T8) e QA (T9): continuam duas tarefas. Com a T6 dividida e a tarefa da página mantida, o plano teria 10 tarefas, acima do teto do programa.
  - **O que foi feito:** a tarefa da página deixou de existir sozinha e entrou na T8, que ficou com jornada completa, conserto, repositório e página, nessa ordem, rodando sozinha. Para ela não carregar a suíte inteira, o CI nasce na T1 (o ponto 3 já pedia), os testes de invariante foram para a T3 e os de acesso e de QR, para a T7. O programa pede que uma tarefa traga `site/`, licença, arquivos de comunidade e CI: é a T8.
  - **Alternativas pesadas e recusadas:** devolver a gerência à tarefa do caixa (é a queixa do próprio ponto 7); juntar os canhotos do cliente com o caixa (as duas áreas de tela mais pesadas numa tarefa); juntar a gerência com a página (mistura cadastro com vitrine e faz a gerência esperar todas as telas).
  - **Custo aceito:** a T8 é a segunda maior tarefa. Está em "Riscos" no plano.

### Como algumas correções foram aplicadas

- **Ponto 6, "defeito que bloqueia volta para correção e o QA confere de novo".** Entrou sem virar uma décima tarefa. A T9 registra o defeito em `docs/validacao.md` e não conserta. A correção é da fase de validação do programa, que já existe depois das tarefas (aceite, revisão final e correção por outro agente), e a conferência é refeita em clone limpo.
- **Ponto 5, PostgreSQL local.** Das duas saídas que o revisor deu, ficou a primeira: binários de `@embedded-postgres/darwin-arm64` iniciados por PHP, como o `turnswap` planejou. Deixar tudo para o CI tiraria deste Mac a única prova com trava de linha de verdade, e o CI não roda sem push. Se os binários não subirem, vale a segunda saída, e isso fica escrito como não testado.
- **Ponto 3, o QR.** A leitura pelo `BarcodeDetector` tinha sido vista no Chrome instalado, que o plano não usa mais. No Chromium do Playwright ela não foi conferida. A prova principal do QR passou a ser a comparação módulo a módulo com o QR gerado para o endereço da mesa; a leitura de volta roda onde a API existir.
- **Ponto 2, "claro e escuro".** Os dois temas seguem o sistema do aparelho, sem botão de tema. É a forma mais curta de cumprir a ficha, e está marcada como simplificação na decisão 19.

### Decidido na segunda revisão sem perguntar

- A unidade pedida pelo celular é de quem pediu; a lançada pelo garçom nasce sem dono; tocar numa unidade livre a leva para o canhoto de quem tocou (decisão 18). O apelido passou a ser único dentro da comanda, porque a inicial marca os itens.
- A gerência ganhou uma terceira página, Casa, para mesas, estações e equipe, que não cabem nas duas páginas da ficha. A página Relatórios é feita pela T6, que já tem os dados do fechamento.
- O cardápio fica dentro da própria comanda, num `<details>` nativo, e não numa tela à parte.
- Um canal de log só, `seatpay`, no lugar dos dois do primeiro plano.
- Todas as rotas nascem na T1, com nome, middleware, Blade intermediária e uma tela provisória única. As tarefas de tela trocam a tela provisória da própria área e não mexem em arquivo de rota.
- O grupo do meio tem quatro tarefas que podem andar juntas (T4 a T7), cada uma com a própria porta. O programa roda duas por vez.
- A T1 voltou para esforço `high`: ficou menor. A T3 segue em `xhigh`.
- `seatpay:site` só copia os dois arquivos de CSS e as fontes para `site/`. Não gera HTML.

## Divisão em etapas da construção (25/12/2026)

O plano não mudou: as 9 tarefas viraram 5 etapas, na ordem das dependências. O que mudou foram três regras do programa, que valem mais que o texto do plano.

| Etapa | Tarefas do plano |
|---|---|
| 1 | T1, fio de ponta a ponta |
| 2 | T3, dinheiro completo |
| 3 | T2 e T4, identidade e celular do cliente |
| 4 | T5, T6 e T7, postos da equipe |
| 5 | T8 e T9, jornada, repositório, página e QA |

- **Navegador só no GitHub Actions.** Opções: Chromium local com um worker (o plano), ou tudo no CI. Ficou o CI, porque o navegador local já travou este Mac duas vezes. `npm run e2e`, `shots` e `record` não rodam aqui; as provas `BUILD npm run e2e` e `SCREEN` do plano passam a ser um push da `work/build`, `gh run watch`, `gh run download` e as fotos olhadas. Custo: minutos do repositório, privado naquela data, então um push por etapa, mais os de conserto.
- **Push só da `work/build`, sem force.** O plano dizia "sem push". Com o push, PostgreSQL e MySQL de serviço e a matriz de navegador passam a rodar de verdade; o resultado vai para `docs/validacao.md` com o número da execução. Sem execução, continua "não testado".
- **Fila `vez pesado 1`**, no lugar de `pesado 3`. As vagas `vez seatpay 1` e `vez tela 1` do plano deixam de ter uso, porque build de teste e navegador saíram do Mac.
- **T2 antes da T4 na mesma etapa, T3 sozinha.** Opções: T2 com T3 (paralelas no plano) ou T2 com T4 (mesma área de tela). Ficou a segunda: a etapa 2 não toca em tela e a 3 não toca em dinheiro, e cada uma se prova sozinha.

## Ajustes antes de publicar (26/12/2026)

- **Repositório público.** Autorizado pelo dono. A página sai pelo GitHub Pages.
- **Remover um aparelho troca o código da mesa.** Opções: só revogar, como era, ou revogar e trocar na mesma trava. Ficou a segunda: a pessoa removida tinha visto o código e voltava com outro apelido. Quem continua na mesa vê o código novo na própria tela. Se nada foi removido, o código não muda.
- **O preço desce uma linha abaixo de 375 px**, na comanda do caixa, do salão e do cliente, que usam a mesma linha. Opções: hifenizar, diminuir a letra ou dar a largura toda ao nome. Ficou a última: o nome não quebra no meio da palavra e a letra continua grande. Um teste mede palavra por palavra em 320 px.
- **Só o Firefox repete teste no CI.** Opções: `failOnFlakyTests`, que reprova a execução inteira quando a segunda tentativa passa, ou repetir só no Firefox. Ficou a segunda, porque o clique perdido é do Firefox do Playwright (ver [T8.md](decisions/T8.md)) e reprovaria mudança de quem não tem culpa. Chromium e WebKit não repetem mais. Custo: teste intermitente só no Firefox passa e aparece como `flaky` no relatório.
- **Fotos versionadas só em 375 e 1440 px.** Eram 35 MB, e viraram 11 MB. O CI continua tirando as seis larguras, no artefato `photos`, e o `.gitignore` segura as outras quatro. O histórico do Git não encolhe, porque não foi reescrito.
- **Commit feito pelo próprio GitHub é aceito na conferência do histórico.** Juntar um pull request pela página grava o endereço do próprio GitHub como autor do envio, e o job `release` reprovaria todo pull request e a `main` depois da junção.

## Suíte inteira em MySQL e PostgreSQL (26/12/2026)

- **A suíte entra no job que já tinha os bancos.** Opções: um job novo só para o MySQL, ou trocar o passo que rodava só o `SchemaTest`. Ficou a segunda: o serviço já estava de pé e o mesmo passo cobre os três bancos. O job passou de `race` para `suite and race`.
- **`migrate:status` depois da suíte.** O `.env.testing` aponta para o SQLite de memória. Se um dia as variáveis do job deixarem de valer, a suíte passaria no banco errado sem ninguém ver; com esse passo, o job falha.
- **A corrida mista não exige mais um pagamento no meio da disputa.** Opções: repetir o teste quando falhar, ou mudar o que ele cobra. Ficou a segunda. Cada pedido muda a conta, e pagar o valor antigo é recusado de propósito, então zero pagamento é um resultado certo. O teste passou a pagar o que restou depois da disputa e a exigir conta zerada e mesa fechada.
- **Carbon 3.17.0**, por causa dos avisos GHSA-3hfg-7jjg-93f8 e GHSA-5cvh-686p-h46c, que reprovavam o job `audit`.
