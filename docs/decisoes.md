# tapcheck: decisões

As decisões de arquitetura, com alternativa e motivo, estão em `docs/arquitetura.md`. Aqui fica o que foi decidido sem perguntar e o que mudar no caminho. Cada tarefa escreve no próprio arquivo, `docs/decisoes/T<n>.md`.

## Planejamento (23/12/2026)

- **Regras da `style-edsu` que pedem pergunta antes.** Migrações: autorizadas pelo dono no pedido ("migrations próprias do projeto novo são permitidas"). Commits: locais, na `main`, sem push, como manda o programa. Testes unitários: fazem parte da prova exigida. Regra de negócio: as de `docs/objetivo.md` valem como decididas; fora delas, registrar no arquivo da tarefa.
- **Casa de exemplo fictícia**, um boteco com cozinha e bar: 2 estações, 5 categorias, 24 itens, 12 mesas e 5 pessoas da equipe com e-mail `@tapcheck.test`. A T1 escolhe o nome e confere que não é marca conhecida.
- **Taxa de serviço fica fora da v1.** O pedido não cita, e ela muda a conta de cada forma de dividir. O modelo já comporta: entra por unidade.
- **Sem dividir um item entre pessoas.** Quem racha a pizza usa a divisão por igual.
- **A comanda fecha sozinha quando zera** (decisão 7 da arquitetura). Quem quiser pedir mais chama o garçom.
- **Item pedido depois de uma divisão por igual fica fora dela.** A tela mostra "itens novos, fora da divisão". Recalcular as partes já pagas não existe.
- **Só o gerente, o garçom e o caixa cancelam item.** O cliente pede ao garçom. Evita a corrida entre "cancelar" no celular e "começar" na cozinha.
- **Estorno é sempre do pagamento inteiro.** O do caixa exige a comanda aberta e passa pelo estado `refunding`. O automático, da aprovação tardia, funciona também com a comanda fechada e não mexe em item.
- **Código da mesa: 4 dígitos, 8 erros seguidos bloqueiam, 5 erros por minuto por comanda e endereço recebem 429.** Código certo não consome o limite; estourado, aquela comanda naquele endereço recebe 429 até o minuto virar. Pix simulado vence em 10 minutos. Tíquete atrasado depois de 12 minutos. Tudo em `config/tapcheck.php`.
- **Todo item tem preço maior que zero na v1.** Item de R$ 0,00 entra com a cortesia, fora da v1.
- **O caixa cancela Pix pendente de cliente**, pelo mesmo caminho do cliente. Não é "forçar cancelamento": passa pelo provedor e espera a confirmação.
- **Produção só em modo de demonstração**, com `TAPCHECK_DEMO=true`, enquanto o único provedor for o simulado.
- **Sem tema escuro para o cliente.** A estação já é escura por ser trilho de aço; o resto é papel.
- **Só pt-BR.**
- **Vídeo sem baixar nada:** `Page.startScreencast` do Chrome mais o `ffmpeg` da máquina, como o `festa` já fez.

## Conferido e não conferido

- Conferido por execução em 23/12/2026: a trava da comanda e a reivindicação condicional com 40 processos em SQLite 3.54 e PostgreSQL 18.7, e a contraprova. Ver `docs/prototipo/README.md`.
- Conferido nos registros em 23/12/2026: as versões da stack (Packagist e npm), a licença OFL-1.1 das duas fontes no `@fontsource` 5.3.1.
- Conferido por leitura do código instalado em outro projeto desta máquina: `transaction_mode` no SQLite do Laravel 13.49.0, `csp_safe` e a consulta periódica na versão CSP do Livewire 4.4.13, `PHP_CLI_SERVER_WORKERS` no `artisan serve`.
- Conferido por cálculo: os contrastes da tabela de tokens.
- Conferido por leitura do framework instalado (13.49.0) na revisão do plano: `Illuminate\Session\Store::save()` grava todos os atributos da sessão no fim da requisição, sem comparar com o que leu. É a base da decisão 16.
- Conferido por execução na revisão do plano: o Chrome sem janela deste Mac tem `BarcodeDetector` e lista `qr_code` entre os formatos.
- Não conferido: MySQL (a premissa é que o `UPDATE` como primeira instrução dá leitura atual no InnoDB em `REPEATABLE READ`; e que ele recusa `CHECK` em coluna de chave estrangeira com ação referencial, o que vem da documentação, não de execução; o CI prova ou derruba, e ele não roda sem push); `BarcodeDetector` no Chrome do Linux do CI; as regras dentro do Laravel; cancelamento de item dentro de divisão; o estorno em duas etapas; celular de verdade; as fontes e os carimbos na tela.

## Crítica do próprio plano

O que foi posto em dúvida antes de fechar, e como ficou.

- **"Um contador de saldo com `UPDATE` condicional não bastava?"** Basta para um número. Não basta para a divisão por igual e para o fechamento, que leem várias linhas. A primeira versão do desenho tinha pagamento de valor solto sobre o saldo; foi trocada pela foto das unidades porque, depois de alguém pagar "um terço", quem dividisse por item veria itens pagos como livres.
- **"Uma linha por unidade não incha?"** Uma mesa de 8 pessoas numa noite longa dá umas 150 linhas. Limite de 20 por linha e 50 por pedido.
- **"Consulta periódica aguenta?"** 30 mesas com 4 aparelhos consultando a cada 4 s são 30 requisições por segundo, cada uma com poucas leituras. Serve para uma casa. O teto e a saída estão na decisão 8.
- **"Fechar sozinha não atrapalha quem quer mais uma?"** Atrapalha um pouco. Ganha-se código que morre com a conta e mesa que libera sem depender de ninguém. Se o dono preferir o contrário, é uma condição na `SessionLock` (`closeIfSettled`) e um botão no salão.
- **"Três tarefas paralelas não colidem?"** O risco é real. Por isso a T2 cria antes todas as entradas do Vite, as rotas já nascem separadas por área na T1, cada tarefa tem seus arquivos de CSS e sua seção do `/design-system`, e build e teste de navegador passam por uma vaga só.
- **"A T1 está grande."** Está. Ela leva o esquema inteiro para que ninguém depois altere tabela com `CHECK`, e leva a trava para que nenhuma tela nasça sem ela. As telas dela são simples de propósito.
- **Premissa mais frágil:** o MySQL. Se o CI derrubar, a saída é abrir a transação com `SELECT ... FOR UPDATE` na linha da comanda só naquele banco, dentro da `SessionLock`, sem mudar quem a chama.

## Revisão do plano (23/12/2026)

O plano foi reprovado com 12 pontos: 3 que bloqueiam e 9 menores. Todos foram conferidos e todos procedem. Nenhum foi rejeitado por inteiro; em cinco, uma parte da correção sugerida foi trocada por outra, e o motivo está abaixo. As correções estão em `objetivo.md`, `arquitetura.md` e `plano.md`.

### O que entrou

| Ponto | Onde ficou |
|---|---|
| 1. Sessão do Laravel perde escrita com `wire:poll` | arquitetura, "Dados" e decisão 16; critério 6; testes da T1 |
| 2. Estorno sem estado intermediário e sem caminho com a comanda fechada | arquitetura, "O modelo da conta" e decisão 17; critérios 20 e 26; esquema na T1 e testes na T3 |
| 3. Limite de 5 tentativas por endereço barra a mesa | critério 3; decisão 6; teste das oito entradas na T1; proxies confiáveis em "Portas e ambiente" e no README |
| 4. Valores zero | arquitetura, "O modelo da conta"; critérios 12, 21 e 27; `CHECK price_cents > 0`; faixa do teste de propriedade na T3 |
| 5. Comanda aberta com saldo zero | `closeIfSettled` na `SessionLock` (decisões 1 e 7); critério 27; teste na T3 |
| 6. Aparelho segura a conta e o caixa não resolve | critérios 18 e 26; "Falhas"; T3 e T6 |
| 7. Simulado em produção | decisão 10; critério 33; teste na T1 |
| 8. README afirmando prova de MySQL | critérios 14 e 35; "Portas e ambiente"; T7; chave estrangeira sem ação referencial em "Dados" |
| 9. Posse de arquivos | plano: T8 não conserta e a T9 conserta tudo; `app/Services/Manage/**` na T6; `:memory:` no `.env.testing` |
| 10. Fórmula no CSV | critério 28; "Segurança"; teste na T6 |
| 11. Estação autorizada só por papel | critério 23; "Fluxo" e "Segurança"; testes na T1 e na T5 |
| 12. `BarcodeDetector` no CI | T8: o `qr.spec` se pula com motivo; "O que depende de terceiros" |

### Partes da correção sugerida que foram rejeitadas

- **Ponto 1, bloqueio de sessão do Laravel na rota de atualização do Livewire.** Rejeitado. Põe em fila todas as requisições do aparelho, inclusive a consulta de 2 s da tela do Pix; exige cache com trava atômica; não cobre as rotas `GET`; e o defeito volta no dia em que alguém registrar uma rota sem o bloqueio. Tirar o estado da sessão resolve sem depender de configuração.
- **Ponto 1, carrinho do cliente no estado do componente Livewire.** Rejeitado para o cliente: recarregar a página, ou o celular descartar a aba, apagaria o carrinho, e duas abas teriam carrinhos diferentes. Ficou a tabela `cart_lines`. Para o garçom, que lança numa tela só, o estado do componente serve e foi o escolhido.
- **Ponto 1, além do pedido.** O revisor citou que a mesma corrida apagaria o `guest_id`, mas a correção só falava de carrinho e token. O aparelho também saiu da sessão: cookie próprio, com o SHA-256 no banco.
- **Ponto 4, "unidade de preço zero não conta como falta".** Rejeitado em favor da outra saída do próprio revisor, `price_cents > 0` na v1. Preço zero só existe como cortesia, que já estava fora da v1, e tratá-lo exigiria uma exceção em cada conta de "o que falta".
- **Ponto 9, "dar `resources/**` à T7 nas correções" e "uma rodada de conserto depois da T9, seguida de nova conferência".** A intenção entrou, a forma não. Com QA, conserto e nova conferência em tarefas separadas, o plano passaria de 9 tarefas, que é o teto do programa. Ficou assim: o testador e o QA são a T8, que não conserta nada; a T9 conserta qualquer arquivo, inclusive `resources/**` e os congelados, e refaz a conferência em clone limpo; a mídia foi para a T7, com a página. Custo aceito: a segunda conferência é feita por quem consertou. Ela vale pelo comando e pela saída gravados em `docs/validacao.md`, e o revisor do programa ainda olha depois.
- **Ponto 10, "deixar o apelido fora do CSV".** Rejeitado em favor do apóstrofo: o caixa quer saber quem pagou, e a proteção vale para todo texto de pessoa, não só para o apelido.

### Decidido na revisão sem perguntar

- Estourado o limite de erros do código, até o código certo recebe 429 naquela comanda e endereço, até o minuto virar. Sem isso o limite não limitaria nada.
- `refunding` de aprovação tardia não impede a comanda de fechar (ele não segura item), mas impede o fechamento do dia, porque é dinheiro em trânsito.
- Estorno de dinheiro e de maquininha não tem etapa intermediária: não há provedor para esperar.
- `EqualSplit::parts` recusa valor menor que N. No recálculo depois de cancelar item, sobram tantas partes em aberto quantos centavos houver, no máximo as que já existiam.
- A T1 subiu para esforço `xhigh`, como a T3 já era: o esquema dela agora carrega o estorno em duas etapas e o estado fora da sessão, e `database/**` congela depois dela.
