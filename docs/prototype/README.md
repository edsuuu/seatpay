# Protótipo do planejamento

Descartável. Rodado em 23/12/2026 numa pasta temporária, que já foi apagada. O código dele não está mais no repositório: fica só este resumo do resultado, e o histórico do Git guarda o resto.

## Corrida: dois celulares pedindo e pagando a mesma mesa

Quarenta processos PHP largaram no mesmo instante contra a mesma comanda. Cada um, em 8 rodadas: fez pedido, pagou tudo, pagou três unidades disputadas, dividiu o que estava livre em 3 partes, pagou uma parte, deixou um pagamento falhar, entregou o aviso de aprovação duas vezes e tentou fechar. Dez processos usaram cada um dos 4 tokens repetidos (o toque duplo).

A regra provada tem duas peças:

1. **Trava da comanda.** Toda operação de dinheiro abre a transação com `UPDATE sessions SET bill_version = bill_version + 1 WHERE id = ? AND status = 'open'`. Zero linhas: a comanda já fechou e nada é feito. Uma linha: os outros processos da mesma comanda esperam até o commit.
2. **Reivindicação condicional.** Unidade e parte só entram num pagamento com `UPDATE ... SET payment_id = ? WHERE payment_id IS NULL`, e o número de linhas afetadas tem de ser o esperado.

Conferido no fim de cada rodada: todo pagamento vivo cobre exatamente o que cobrou; nada fica preso em pagamento que falhou; a soma das partes de cada divisão é a soma das unidades que ela cobre; a comanda está fechada, sem unidade de fora e sem pendência; a soma dos aprovados é a soma das unidades; nenhum token gerou dois pagamentos.

| Banco | Rodadas | Resultado | Na rodada mais disputada |
|---|---|---|---|
| SQLite 3.54 (WAL, `BEGIN IMMEDIATE`, `busy_timeout`) | 5 | invariantes OK em 4; a outra acusou só o erro de conferência descrito abaixo | 42 unidades, 25 pagamentos aprovados, 7 falhos, 5 divisões, R$ 696,63 pagos de R$ 696,63 |
| PostgreSQL 18.7 (pacote `embedded-postgres` 18.7.0-beta.19, em Node, porta 4361, `read committed`) | 3 | invariantes OK nas 3 | 79 unidades, 37 aprovados, 32 falhos, 14 divisões, R$ 1.435,93 pagos de R$ 1.435,93 |

A rodada acusada em SQLite falhou por erro da conferência, não da trava: ela exigia exatamente 4 pagamentos com token repetido, e naquela rodada uma das 4 unidades já tinha sido paga por um "pagar tudo" antes (3 pagamentos, o que é certo). Os outros invariantes passaram. A conferência passou a exigir no máximo 4, e as rodadas seguintes, inclusive as do PostgreSQL, usaram essa versão. Antes do cenário final houve 3 rodadas de um cenário mais raso em SQLite, também sem falha.

Contraprova, na mesma corrida, em outra comanda de R$ 100,00: a versão ingênua (ler o que está livre, decidir no PHP e gravar sem condição) cobrou de R$ 900,00 a R$ 4.000,00. É o que `lockForUpdate()` vira no SQLite, onde a trava de linha não existe.

## O que o protótipo não provou

- MySQL: não há neste Mac. Fica para o CI.
- Cancelamento de item dentro de divisão, estorno em duas etapas e as mesmas regras dentro do Laravel.
- O fechamento do dia disputando com abrir, pagar e fechar mesa (decisão 13 da arquitetura). A T3 prova.
- O PostgreSQL iniciado por PHP. No protótipo quem subia o banco era um pacote em Node. No projeto não há Node como ferramenta: `tools/pg/race.php` chama direto os binários de `@embedded-postgres/darwin-arm64` (decisão 22 da arquitetura). Esse caminho ainda não foi executado e é a primeira coisa que a T3 prova.
