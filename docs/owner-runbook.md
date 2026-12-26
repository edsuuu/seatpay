# Roteiro do dono

O que só quem é dono do repositório pode fazer. Nada disto foi feito durante a construção.

## 1. Juntar a branch

1. Abra o pull request de `work/build` para `main` e confira se a última execução do CI está verde.
2. Depois de juntar, troque o gatilho de `.github/workflows/ci.yml` para `branches: [main]` e acrescente `pull_request`. Hoje ele só roda na `work/build`.

## 2. Ligar a página

1. Em Settings, Pages, escolha **GitHub Actions** como origem. O `pages.yml` só dispara na `main`, com mudança em `site/`.
2. Depois da primeira publicação, abra `https://edsuuu.github.io/seatpay/` no celular e no computador.
3. Ponha o endereço no campo "Website" do repositório e, se quiser, no README.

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
