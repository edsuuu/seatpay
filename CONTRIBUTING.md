# Como contribuir

Obrigado por ajudar. Para mudança grande (tela nova, regra nova, coluna no banco), abra uma issue antes, para combinar o caminho. Para começar, há tarefas pequenas em [docs/first-tasks.md](docs/first-tasks.md).

## Preparar

Siga "Instalar" no [README](README.md). Quem mexe no CSS ou no JavaScript roda `npx vite` em outro terminal, e a tela atualiza enquanto você edita.

O mapa do código está em [docs/arquitetura.md](docs/arquitetura.md). Em resumo:

| Pasta | O que mora ali |
|---|---|
| `app/Domain` | regra que não precisa de banco: divisão, dinheiro, situações |
| `app/Services` | tudo o que grava, uma pasta por assunto |
| `app/Services/Queries` | leituras das telas |
| `app/Gateways/Payments` | a interface do provedor e o simulado |
| `app/Livewire` | as telas, uma pasta por posto |
| `resources/css/tab.css` | a comanda de papel, usada pelo produto e pela página |

## Regras do código

- Código em inglês. Rota, texto de tela, comentário e documento em português.
- `declare(strict_types=1)`, classes `final`, retorno antecipado, nomes sem abreviação.
- Dinheiro é `int` em centavos, em coluna terminada em `_cents`. Nada de `float`.
- O que muda a conta passa por `SessionLock::run`. Dentro dela não há chamada de rede.
- Item e parte só entram num pagamento por `UPDATE` condicional, conferindo quantas linhas mudaram.
- Carrinho, token de envio e aparelho nunca vão para a sessão do Laravel.
- A aparência usa `resources/css/tokens.css` e os componentes de `resources/views/components`. Em ambiente local, `/design-system` mostra os do cliente.
- Toda tela funciona de 320 a 1920 px, só com teclado, nos dois temas e com movimento reduzido. Alvo de toque de 44 px.
- A menor mudança que resolve. Dependência nova precisa de motivo.

## Antes do pull request

```bash
composer check
composer race       # se mexeu em pedido, conta, pagamento ou fechamento
composer release
```

Mudança de comportamento leva teste. Rota ou ação nova entra em `tests/Feature/Access/AccessMatrixTest.php`, e tela nova entra numa lista de `tests/e2e/screens/`: os dois testes reprovam quando falta.

Para os testes de navegador:

```bash
npx playwright install chromium firefox webkit   # só na primeira vez
npm run e2e -- journey --project=chromium
```

Sem filtro, `npm run e2e` passa cada tela por seis larguras, dois temas e com e sem movimento nos três navegadores, e demora. O GitHub Actions faz isso.

Mudou `tokens.css`, `tab.css` ou uma fonte? Rode `php artisan seatpay:site`, que copia os arquivos para a página.

Commits curtos, um assunto cada: `tipo: descrição` (`feat`, `fix`, `docs`, `test`, `refactor`). Use neles o e-mail privado que o GitHub dá em Settings, Emails: `composer release` reprova e-mail de verdade no histórico.

Ao contribuir você concorda em publicar a sua parte sob a [licença MIT](LICENSE) e em seguir o [código de conduta](CODE_OF_CONDUCT.md).
