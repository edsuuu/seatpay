# Roteiro do dono

O que depende de quem é dono do repositório.

## 1. Repositório e CI

O repositório é público, autorizado pelo dono em 26/12/2026. Mudança entra por pull request para a `main`, e o CI roda em cada pull request e a cada push na `main`. Push na `main` que só muda documento não roda.

## 2. Página

1. Em Settings, Pages, a origem é **GitHub Actions**. O `pages.yml` publica quando a `main` muda em `site/`, e também à mão, em Actions, Pages, Run workflow.
2. Depois de uma publicação, abra `https://edsuuu.github.io/seatpay/` no celular e no computador.
3. O endereço vai no campo "Website" do repositório.

## 3. Celular de verdade

É o ponto que nenhuma máquina de teste cobriu: câmera, QR impresso e rede da casa.

1. No computador, descubra o endereço dele na rede local (no Mac, `ipconfig getifaddr en0`).
2. No `.env`, ponha `APP_URL=http://ENDERECO:4360` e rode `php artisan config:clear`.
3. Suba com `php artisan serve --host=0.0.0.0 --port=4360`. Isso abre a porta para a rede: use uma rede sua e encerre no fim.
4. Entre como gerência, abra Casa, folha de QR, e imprima ou deixe na tela.
5. Entre como garçom em outro aparelho e abra a mesa.
6. Com dois celulares, leia o QR pela câmera, entre, peça, divida e pague.
7. Confira: a câmera abre o endereço certo; o teclado do código é numérico; nada rola de lado; os dois veem a mesma conta; o Pix simulado abre e volta.
8. Anote aparelho, sistema, navegador e resultado em [validacao.md](validacao.md), no critério 1.

A cópia do código Pix pelo botão exige HTTPS ou `127.0.0.1`. Pela rede local ele só marca o texto, e isso é esperado.

## 4. Segurança do repositório

- Em Settings, Security: ligue "Private vulnerability reporting", que o `SECURITY.md` usa, e o Dependabot.
- Proteja a `main` exigindo os jobs do CI.

## 5. Antes de receber dinheiro de verdade

A v1 não faz isso. O caminho é escrever um provedor que implemente `app/Gateways/Payments/PaymentGatewayInterface.php`, com conta e chaves suas, e repetir a corrida e os testes de aviso com o ambiente de testes dele.

Antes de ligar esse provedor, mude também a conciliação. Hoje `PaymentService::reconcile` (`app/Services/Payments/PaymentService.php`) relê só os pagamentos pendentes e em estorno. Se o provedor aprovar um Pix que aqui já foi recusado, vencido ou cancelado, e o aviso se perder, ninguém descobre: o cliente pagou e o dinheiro não volta.

1. Em `reconcile`, releia também os pagamentos `declined`, `expired` e `canceled` cujo `updated_at` é das últimas 24 horas. O `sync` já sabe o que fazer com eles: a aprovação tardia vira estorno sozinha.
2. O número que `reconcile` devolve continua contando só os pendentes e em estorno.
3. Teste: aprove no provedor um pagamento vencido, não entregue o aviso, rode `php artisan seatpay:reconcile` e confira que ele termina `refunded`. Um encerrado há mais de 24 horas não é relido.
4. Confira no contrato do provedor por quanto tempo ele ainda pode aprovar um Pix encerrado. Se passar de 24 horas, aumente a janela.
