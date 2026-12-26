# seatpay

Comanda por QR code com pagamento na mesa, para bar e restaurante. A mesa lê o QR, vê o cardápio, pede, acompanha e paga pelo celular, sem instalar nada. Cada item leva a inicial de quem pediu, e cada pessoa paga o seu canhoto, uma parte igual ou a mesa toda.

[English version](README.en.md) · Licença [MIT](LICENSE)

> **O pagamento é simulado.** Nenhum dinheiro é cobrado nem recebido. Com `APP_ENV=production` o sistema se recusa a subir, a não ser que `SEATPAY_DEMO=true` esteja escrito no ambiente. Serve para demonstração e estudo, e a interface do provedor já é a que um Pix de verdade usaria.

![Primeira dobra da página: a comanda da mesa 12 na parede vermelha, com a inicial de quem pediu em cada item e o pé rasgado em dois canhotos](docs/evidence/design/site/first-fold-1440x900.webp)

| No celular de quem pede | Na cozinha |
|---|---|
| <img src="site/media/following-light.webp" width="240" alt="Comanda no celular, com os itens, a inicial de quem pediu e o carimbo da situação"> | <img src="site/media/rail-light.webp" width="560" alt="Trilho da cozinha com as comandas lado a lado"> |

Uma instalação atende uma casa. O vídeo de uma mesa do começo ao fim está em [site/media/table.mp4](site/media/table.mp4).

## Instalar

Precisa de PHP 8.4 (com `intl` e `pdo_sqlite`), Composer 2 e Node 24. O banco é um arquivo SQLite, sem serviço para configurar.

```bash
git clone https://github.com/edsuuu/seatpay.git
cd seatpay
composer setup
php artisan seatpay:demo --night
php artisan serve --port=4360
```

- `composer setup` instala as dependências, cria o `.env` e o banco, roda as migrações e gera o CSS e o JavaScript.
- `seatpay:demo --night` carrega uma casa inventada com 12 mesas e 24 itens, uma noite já fechada e uma mesa aberta. No fim ele escreve o código e o endereço dessa mesa. Sem `--night` vem só a casa. Ele só entra em base vazia.

Abra `http://127.0.0.1:4360/entrar`. Cada pessoa cai direto na tela do seu posto; a senha de exemplo é `boteco-de-teste`:

| Posto | E-mail | Tela |
|---|---|---|
| Garçom | `garcom@seatpay.test` | mesas em grade e o que está pronto para levar |
| Cozinha | `cozinha@seatpay.test` | trilho de comandas da cozinha |
| Bar | `bar@seatpay.test` | trilho de comandas do bar |
| Caixa | `caixa@seatpay.test` | contas abertas e fechamento do dia |
| Gerência | `gerente@seatpay.test` | todas, mais cardápio, casa e relatórios |

Para começar com a sua casa, no lugar da demonstração:

```bash
php artisan seatpay:create-manager "Nome da pessoa" pessoa@exemplo.com
```

A senha é pedida no terminal. Depois a gerência cadastra estações, cardápio, mesas e equipe pelas telas.

## Uma mesa do começo ao fim

Use uma janela para cada pessoa (as anônimas servem de celular):

1. **Garçom:** toque numa mesa livre e em "Abrir mesa". Aparecem o código de 4 números e o endereço do QR.
2. **Duas pessoas:** cada uma abre o endereço da mesa numa janela anônima diferente, informa o código e um apelido, escolhe no cardápio e toca em "Enviar pedido".
3. **Cozinha e bar:** cada estação vê só as suas linhas. Toque na comanda, depois em "Começar" e "Pronto". A situação muda no celular sem recarregar.
4. **Dividir:** no pé da comanda, uma pessoa paga o próprio canhoto. Outra abre "Dividir por igual" e rasga o resto em partes.
5. **Pagar:** o canhoto mostra o QR do Pix simulado. "Abrir o Pix simulado" faz o papel do aplicativo do banco, inclusive o de recusar.
6. **Fim:** quando nada falta, a comanda fecha sozinha com o carimbo "pago" e a mesa volta a livre.
7. **Caixa:** em "Fechar o dia" saem a fita e o CSV. Com alguma mesa aberta, a tela diz qual é e não fecha.

A folha de QR para imprimir em A4 está na gerência, na página Casa.

## Como a conta não erra

- Todo valor é inteiro em centavos, e o preço vem sempre do banco.
- Tudo o que mexe na conta passa por uma trava só, a da comanda (`app/Services/Tables/SessionLock.php`). Dois celulares pagando o mesmo item ao mesmo tempo geram um pagamento só.
- Pix recusado, vencido ou cancelado só solta os itens depois que o provedor confirma.
- Estorno tem duas etapas: primeiro fica "em estorno", e só depois da confirmação o item volta a ficar em aberto.

A corrida com 40 processos (`composer race`) prova isso, e a contraprova tira a trava e falha. Os detalhes estão em [docs/arquitetura.md](docs/arquitetura.md).

## Pôr no ar, em modo de demonstração

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://comanda.exemplo.com
SEATPAY_DEMO=true
```

- **HTTPS é obrigatório:** em produção os cookies só viajam por ele, e sem HTTPS ninguém entra.
- **Atrás de proxy ou balanceador**, escreva os endereços dele em `TRUSTED_PROXIES`, separados por vírgula. Sem isso todos os clientes chegam com o endereço do proxy, e o limite de erros do código da mesa passa a valer para a casa inteira.
- **Conciliação:** deixe `php artisan schedule:work` no ar, ou o cron do Laravel. Ela relê os Pix pendentes e repete os estornos que falharam. Não precisa de fila.
- **Banco:** SQLite serve para uma casa pequena num servidor só. Para PostgreSQL ou MySQL, preencha as variáveis `DB_*` do `.env.example`.
- **Cópia:** tudo está no banco. No SQLite, `sqlite3 database/database.sqlite ".backup 'copia.sqlite'"` funciona com o sistema no ar.
- Os dados de exemplo são recusados em produção, porque a senha deles é pública.

## O que foi testado

Resultado da execução [51924364206](https://github.com/edsuuu/seatpay/actions/runs/51924364206) do GitHub Actions, em Linux:

| O quê | Resultado |
|---|---|
| Suíte completa | passou em SQLite; em PostgreSQL 18 passou só na máquina de quem fez, com `composer race:pg`; em MySQL, **não testado** |
| Corrida com 40 processos e restrições do banco | passou em SQLite, PostgreSQL 18 e MySQL 8.4 |
| Telas em Chromium, Firefox e WebKit, de 320 a 1920 px, nos dois temas, com e sem movimento | passou |
| QR lido de volta por um navegador | **não testado**: os navegadores do CI não têm o leitor; cada etiqueta é comparada módulo a módulo |
| Celular de verdade, Safari do iPhone, leitor de tela e impressão em papel | **não testado** |

O resultado de cada critério, com o comando, está em [docs/validacao.md](docs/validacao.md).

## Limites conhecidos

- O pagamento é simulado: não existe provedor real de Pix, nem cartão no celular.
- Um estorno só se pede com a comanda aberta. Depois de fechada, só o estorno automático de um Pix aprovado tarde.
- Não tem taxa de serviço, gorjeta, couvert, desconto nem cortesia. Todo item custa mais que zero.
- Um item não se divide entre pessoas: para isso existe a divisão por igual.
- As telas consultam o servidor a cada 2 a 4 segundos. Não há WebSocket.
- Na tabela do caixa, em 768 px, valores acima de R$ 9.999,99 encostam no vizinho.
- Redefinir a senha de alguém não derruba quem já entrou. Para tirar a pessoa na hora, desative-a.
- Não tem reserva, fila de espera, entrega, nota fiscal, impressora térmica nem uso sem internet.

## Mexer no código

Laravel 13, Livewire 4 e Tailwind 4. O guia está em [CONTRIBUTING.md](CONTRIBUTING.md), e há tarefas pequenas em [docs/first-tasks.md](docs/first-tasks.md).

| Comando | O que faz |
|---|---|
| `composer check` | formato, análise estática e testes |
| `composer race` | a corrida, com processos de verdade |
| `composer race:pg` | a mesma corrida em PostgreSQL local (Mac com Apple Silicon) |
| `composer release` | confere o repositório e a página |
| `composer leftovers` | procura servidor ou banco de teste esquecido |
| `npm run e2e` | testes de navegador |

Falha de segurança não vai em issue: veja [SECURITY.md](SECURITY.md). Fontes e ícones de terceiros estão em [NOTICE](NOTICE).
