# seatpay: validação

Conferida em 26/12/2026, na branch `work/build`, commit `59618e6`. Os critérios estão em [objetivo.md](objetivo.md).

**Quem conferiu.** O plano pedia um QA que não tivesse escrito o código. Aqui foi o mesmo agente que fez a última etapa, então a independência foi menor. Também não houve navegador neste Mac, por regra: o roteiro foi percorrido por HTTP, usando os botões e os dados que cada tela entregou, e tudo o que é de tela veio do GitHub Actions.

**Depois da revisão independente** entraram ajustes pequenos (lista em [decisoes.md](decisoes.md), "Ajustes antes de publicar"). Eles estão na seção "Ajustes antes de publicar", com a execução do CI que os provou. As tabelas abaixo são da conferência no commit `59618e6`.

**Resumo:** os 37 critérios passaram no que dava para testar. Continuam **não testados** o celular de verdade, a câmera lendo o QR, o Safari do iPhone, o leitor de tela e a impressão em papel. A suíte completa em MySQL, que faltava, passou em 26/12/2026: ver "Suíte inteira nos três bancos".

## Comandos

| Comando | Onde | Resultado |
|---|---|---|
| `composer setup` e `php artisan seatpay:demo --night` | clone limpo | saída 0; "12 mesas, 24 itens, 5 pessoas", "14 comandas, 217 itens" |
| `composer check` | clone limpo | saída 0; "317 passed (21500 assertions)" |
| `composer race` | clone limpo | saída 0; "15 passed (76 assertions)" |
| `composer release` | clone limpo | saída 0; "36 passed (997 assertions)" |
| `composer race:pg` | pasta de trabalho | saída 0; a suíte em PostgreSQL 18 deu "1 skipped, 316 passed" e a corrida, "15 passed" |
| `composer leftovers` | pasta de trabalho | "Nada sobrou." |
| roteiro do README por HTTP, porta 4368 | clone limpo | 28 passos, todos certos |

## GitHub Actions

Execução [51924364206](https://github.com/edsuuu/seatpay/actions/runs/51924364206):

| Job | Resultado |
|---|---|
| check | passou, 317 testes |
| race (SQLite, PostgreSQL 18, MySQL 8.4) | passou nos três, 15 testes cada |
| browser (Chromium, Firefox, WebKit) | passou, 114 testes e 1 pulado em cada motor; mais 74 telas fotografadas |
| release, com a instalação do README do zero | passou |
| audit (`composer audit` e `npm audit --omit=dev`) | passou, sem aviso |
| record (prints e vídeo) | passou |

Nenhum teste precisou da segunda tentativa. O teste pulado em cada navegador é a leitura do QR por `BarcodeDetector`.

## Ajustes antes de publicar

Na pasta de trabalho, em 26/12/2026: `composer check` com "318 passed (21550 assertions)", `composer race` com "15 passed" e `composer release` com "36 passed", os três com saída 0.

Execução [51930797254](https://github.com/edsuuu/seatpay/actions/runs/51930797254), commit `7591b1b`, todos os jobs verdes: check com 318 testes, corrida em SQLite, PostgreSQL 18 e MySQL 8.4 com 15 cada, e 115 testes com 1 pulado no Chromium, no Firefox e no WebKit. Nenhum precisou da segunda tentativa.

| Ajuste | Prova |
|---|---|
| Remover um aparelho troca o código da mesa (critérios 4 e 25) | `ManualCloseTest`, "removing a device changes the code": o código antigo é recusado, o novo entra e quem estava continua pedindo |
| O nome do item não quebra no meio da palavra em 320 px (critério 32) | `cashier.spec`, "no word of an item name breaks on the smallest phone", nos três motores; fotos do caixa, do cliente e da página em 320 px olhadas |
| Só o Firefox repete teste | `playwright.config.ts` |

## Suíte inteira nos três bancos

Execução [51971349097](https://github.com/edsuuu/seatpay/actions/runs/51971349097), em 26/12/2026. O job `suite and race` roda `vendor/bin/pest --configuration=phpunit.xml`, depois `composer race` e `composer leftovers`.

| Banco | Suíte | Corrida |
|---|---|---|
| SQLite | 318 passaram | 15 passaram |
| PostgreSQL 18 | 317 passaram, 1 pulado, 193 s | 15 passaram |
| MySQL 8.4 | 317 passaram, 1 pulado, 61 s | 15 passaram |

- **O teste pulado** é o das cenas do navegador, que só existem em SQLite.
- **A suíte rodou mesmo no servidor:** `php artisan migrate:status`, logo depois dela, lista as 21 migrações como executadas no banco do serviço. Se a suíte cair no SQLite de memória, esse passo falha.
- **O que apareceu:** nenhum defeito do produto em MySQL. Um teste da corrida falhou uma vez, na execução [51970633617](https://github.com/edsuuu/seatpay/actions/runs/51970633617): 40 processos pedindo e pagando a mesma mesa. Ele exigia ao menos um pagamento aprovado no meio da disputa. O produto recusa o pagamento quando a conta mudou desde que a tela mostrou o valor, então pode não sobrar nenhum. Agora o teste cobra o que vale sempre: parada a disputa, um último pagamento zera a conta e fecha a mesa.
- **O job `audit`** acusou o Carbon 3.16.1 (GHSA-3hfg-7jjg-93f8 e GHSA-5cvh-686p-h46c), avisos novos daquele dia. Subiu para 3.17.0.

## Critérios

### Cliente no celular

| Nº | Prova | Resultado |
|---|---|---|
| 1 | `guest/entry` e `guest/closed-table` na matriz do CI, de 320 a 1920 px; passo "cardápio aparece antes de entrar" no clone; `MenuScreenTest` | passou |
| 2 | `TableSessionTest`, "without an open session the menu shows and nobody joins or orders"; tela `guest/closed-table` | passou |
| 3 | `EntryLimitTest`: bloqueio no oitavo erro, 429 no sexto do minuto, oito amigos no mesmo Wi-Fi; código errado e apelido repetido no clone | passou |
| 4 | `security.spec`, "a device of one table neither sees nor touches another", com o identificador trocado no corpo; `AccessMatrixTest`; `TableSessionTest`, aparelho removido | passou |
| 5 | `DomainTest`, opções inválidas; `OrderTest`, "the browser has no way to send a price" e "a tampered cart line is checked again" | passou |
| 6 | `OrderTest`: token repetido, token antigo com conteúdo novo e sessão regravada por requisição lenta | passou |
| 7 | `OrderTest`, "a sold out item brings the whole order down and is named"; tela `guest/sold-out-in-cart` | passou |
| 8 | `journey.spec` e `station.spec` no CI, com o prazo de 5 s medido; situação pronto e entregue no clone | passou |
| 9 | `BillScreenTest`, "the stubs always add up to the bill"; `DomainTest`; `InvariantsTest` | passou |

### Pagamento e divisão

| Nº | Prova | Resultado |
|---|---|---|
| 10 | `PaymentTest`, "paying the whole table closes the tab and frees the table"; no clone a comanda fechou e a Mesa 7 voltou a livre | passou |
| 11 | `BillTest` e `StubPaymentTest`; `bill.spec` no CI | passou |
| 12 | `DomainTest`, "one hundred reais in three" e "equal split", de 2 a 20 partes; no clone, R$ 45,00 em 22,50 e 22,50 | passou |
| 13 | `composer race`, "40 processes paying the same unit and the same share make one payment of each" | passou |
| 14 | `composer race` em SQLite no clone; `composer race:pg` em PostgreSQL neste Mac; os três bancos no CI 51924364206 | passou |
| 15 | `composer race`, os três testes "counterproof": sem a trava, a mesma corrida cobra a mais e fecha errado | passou |
| 16 | `PaymentTest`, "an order placed while someone pays keeps the tab open"; `bill.spec` | passou |
| 17 | `PaymentTest`: assinatura errada ou vencida dá 401, aviso repetido aplica uma vez, estado lido no provedor | passou |
| 18 | `SettlementTest`: recusa, cancelamento por quem iniciou e pelo caixa, vencimento e provedor fora do ar; recusa e novo pagamento no clone | passou |
| 19 | `SettlementTest`, "a charge whose answer was lost is found by the reference" | passou |
| 20 | `SettlementTest`, "a late approval is refunded even with the tab and the day closed". Se o aviso da aprovação tardia se perder, a descoberta depende do reenvio do provedor | passou |
| 21 | `ArchitectureTest`, "no float on the way of money"; `SchemaTest`, "money columns are whole numbers" e as recusas do banco; `MenuTest`, preço zero ou negativo | passou |

### Cozinha, bar e salão

| Nº | Prova | Resultado |
|---|---|---|
| 22 | `BoardTest`, "a mixed order becomes one ticket at each station"; no clone a cozinha não viu a bebida e o bar não viu os pratos | passou |
| 23 | `KitchenTest` e `BoardTest`; `station.spec`, duas telas no mesmo pedido; `security.spec`, o Bar agindo na Cozinha pelo corpo do Livewire | passou |
| 24 | `station.spec`, "shows up on the phone within five seconds" | passou |
| 25 | `FloorTest`; `floor.spec`; `composer race`, "ten waiters opening the same table get one session" | passou |

### Caixa

| Nº | Prova | Resultado |
|---|---|---|
| 26 | `CashierTest`; `cashier.spec`; `composer race`, "ten cashiers refunding the same payment make one refund"; Mesa 4 recebida em dinheiro no clone | passou |
| 27 | `WaiterOrderTest`, os testes "canceling" (livre, pago, dentro da divisão, último item) | passou |
| 28 | `DayClosingTest`, `ClosingExportTest` e as duas corridas de fechamento; no clone, recusa com a Mesa 4 aberta, fita de R$ 469,00 e CSV | passou |

### Gerência

| Nº | Prova | Resultado |
|---|---|---|
| 29 | `HouseTest` e `MenuTest`; `manage.spec`; cada etiqueta comparada módulo a módulo. A leitura do QR por navegador foi pulada: os do CI não têm `BarcodeDetector` | passou; leitura por câmera **não testada** |
| 30 | `AccessMatrixTest`, toda rota e toda ação por cinco perfis; `security.spec`, rota da equipe sem papel | passou |

### Qualidade

| Nº | Prova | Resultado |
|---|---|---|
| 31 | `security.spec`, HTML no apelido e na observação; CSP conferida em toda tela aberta pelos testes | passou |
| 32 | CI 51924364206, `screens.spec` nos três motores: 74 telas, seis larguras, dois temas, com e sem movimento. Fluxos por teclado em `journey`, `bill` e `station`. Nada disso rodou neste Mac | passou no CI; celular de verdade **não testado** |
| 33 | `ProductionTest`; no clone, `APP_ENV=production` respondeu 500 com o motivo no log e, com `SEATPAY_DEMO=true`, subiu; faixa vista no canhoto e no recibo | passou |
| 34 | Clone limpo, só com o README: roteiro inteiro por HTTP, do login ao fechamento. Primeiro falhou, veja o defeito 1 | passou depois do conserto |
| 35 | `check`, `race` e `release` no clone, `race:pg` na pasta de trabalho, navegador e MySQL só no CI 51924364206; suíte inteira em PostgreSQL e MySQL no CI 51971349097 | passou, com o navegador no CI no lugar do Mac |
| 36 | `composer release`, 36 testes; leitura dos arquivos | passou |
| 37 | `site.spec` e `site/home` na matriz do CI 51924364206; fotos da página vistas nas seis larguras; vídeo de 45 s visto em quadros | passou |

## Defeitos

1. **`composer setup` parava numa instalação nova** (critério 34). O Composer só troca `@php` no começo da linha, e a geração da chave vinha depois de um `||`. Sem ela não havia tabela, e o `seatpay:demo` do README também falhava. Consertado em `85fd1a5`, com teste em `RepositoryTest`, e o CI agora percorre a instalação do zero. Conferido de novo em clone limpo: passou.
2. **O nome da parte encostava no valor** na página, em 1440 px, por causa do giro do canhoto (critérios 32 e 37). Pego pela matriz na execução 51921915822 e consertado em `59618e6`. Conferido na execução 51924364206: passou.
3. **O cardápio sempre aberto no computador mostrava um sinal de fechar** que não fazia nada (critério 32). Consertado em `0077023`, com teste em `guest.spec`.

Nenhum defeito aberto.

## Fotos

Em [evidence/design](evidence/design): 74 telas em 375 e 1440 px, nos dois temas, tiradas no Chromium do CI. As outras quatro larguras saem no artefato `photos` de cada execução. Foram olhadas todas as telas do produto em 375 px no tema claro e em 1440 px no escuro, e a página nas seis larguras e nos dois temas. As outras combinações passaram pela matriz, mas não foram olhadas uma a uma. O teste das fotos reprova e-mail que não seja de exemplo e caminho de pasta pessoal.

## Checklist final do plano

- [x] Os 37 critérios com comando ou evidência e resultado
- [x] `check`, `race` e `release` do zero num clone novo; `race:pg` na pasta de trabalho
- [ ] Fluxos de navegador neste Mac: **não rodaram**, porque o navegador é proibido aqui. Rodaram no CI, nos três motores
- [x] Nenhum pago maior que o total, comanda fechada com item sem pagamento ou item preso (corrida e `InvariantsTest`)
- [x] Nenhuma comanda aberta em fechamento, nem fechada fora de todos (corrida do fechamento)
- [x] Nenhum aparelho pede ou paga fora da própria comanda
- [x] Nenhuma violação de CSP; `script-src` sem `unsafe-eval` nem `unsafe-inline`
- [x] Fotos nas seis larguras e nos dois temas; olhadas na parte descrita em "Fotos"
- [x] Telas e página comparadas com a ficha de design; primeira dobra em `evidence/design/site/first-fold-1440x900.webp`
- [x] Nenhum `float` no dinheiro e nenhum valor aceito do navegador
- [x] Faixa de pagamento simulado, e produção só com `SEATPAY_DEMO=true`
- [x] Nenhum carrinho, token ou aparelho na sessão do Laravel; token repetido com conteúdo diferente recusado
- [x] Todo estorno passa por `refunding`, menos dinheiro e maquininha, que voltam num passo só
- [x] Nenhum nome em português no código e nenhuma ferramenta fora de PHP e do Playwright
- [x] Nenhuma chave, e-mail real ou caminho pessoal nos arquivos nem no histórico
- [x] README diz o que é simulado e o que não foi testado
- [x] Página com prints e vídeo do produto real, sem tela provisória
- [x] `composer leftovers` sem achado e temporários apagados
