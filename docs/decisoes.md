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
- **Estorno é sempre do pagamento inteiro**, pelo caixa, com a comanda aberta.
- **Código da mesa: 4 dígitos, 8 erros bloqueiam, 5 tentativas por minuto por endereço.** Pix simulado vence em 10 minutos. Tíquete atrasado depois de 12 minutos. Tudo em `config/tapcheck.php`.
- **Sem tema escuro para o cliente.** A estação já é escura por ser trilho de aço; o resto é papel.
- **Só pt-BR.**
- **Vídeo sem baixar nada:** `Page.startScreencast` do Chrome mais o `ffmpeg` da máquina, como o `festa` já fez.

## Conferido e não conferido

- Conferido por execução em 23/12/2026: a trava da comanda e a reivindicação condicional com 40 processos em SQLite 3.54 e PostgreSQL 18.7, e a contraprova. Ver `docs/prototipo/README.md`.
- Conferido nos registros em 23/12/2026: as versões da stack (Packagist e npm), a licença OFL-1.1 das duas fontes no `@fontsource` 5.3.1.
- Conferido por leitura do código instalado em outro projeto desta máquina: `transaction_mode` no SQLite do Laravel 13.49.0, `csp_safe` e a consulta periódica na versão CSP do Livewire 4.4.13, `PHP_CLI_SERVER_WORKERS` no `artisan serve`.
- Conferido por cálculo: os contrastes da tabela de tokens.
- Não conferido: MySQL (a premissa é que o `UPDATE` como primeira instrução dá leitura atual no InnoDB em `REPEATABLE READ`; o CI prova ou derruba); as regras dentro do Laravel; cancelamento de item dentro de divisão; `BarcodeDetector` no Chrome sem janela; celular de verdade; as fontes e os carimbos na tela.

## Crítica do próprio plano

O que foi posto em dúvida antes de fechar, e como ficou.

- **"Um contador de saldo com `UPDATE` condicional não bastava?"** Basta para um número. Não basta para a divisão por igual e para o fechamento, que leem várias linhas. A primeira versão do desenho tinha pagamento de valor solto sobre o saldo; foi trocada pela foto das unidades porque, depois de alguém pagar "um terço", quem dividisse por item veria itens pagos como livres.
- **"Uma linha por unidade não incha?"** Uma mesa de 8 pessoas numa noite longa dá umas 150 linhas. Limite de 20 por linha e 50 por pedido.
- **"Consulta periódica aguenta?"** 30 mesas com 4 aparelhos consultando a cada 4 s são 30 requisições por segundo, cada uma com poucas leituras. Serve para uma casa. O teto e a saída estão na decisão 8.
- **"Fechar sozinha não atrapalha quem quer mais uma?"** Atrapalha um pouco. Ganha-se código que morre com a conta e mesa que libera sem depender de ninguém. Se o dono preferir o contrário, é uma condição em `PaymentService` e um botão no salão.
- **"Três tarefas paralelas não colidem?"** O risco é real. Por isso a T2 cria antes todas as entradas do Vite, as rotas já nascem separadas por área na T1, cada tarefa tem seus arquivos de CSS e sua seção do `/design-system`, e build e teste de navegador passam por uma vaga só.
- **"A T1 está grande."** Está. Ela leva o esquema inteiro para que ninguém depois altere tabela com `CHECK`, e leva a trava para que nenhuma tela nasça sem ela. As telas dela são simples de propósito.
- **Premissa mais frágil:** o MySQL. Se o CI derrubar, a saída é abrir a transação com `SELECT ... FOR UPDATE` na linha da comanda só naquele banco, dentro da `SessionLock`, sem mudar quem a chama.
