# Primeiras tarefas

Pequenas, com começo e fim, para quem quer conhecer o código. Cada uma diz onde mexer e o que prova que ficou pronto.

## 1. Mostrar os componentes dos postos no `/design-system`

Hoje a página só mostra os do cliente. Faltam a comanda do trilho, a mesa da grade, a linha do caixa e a fita.

- Onde: `resources/views/design-system/`, um arquivo por posto, incluído em `resources/views/pages/design-system.blade.php`.
- Pronto quando: cada componente aparece em todos os estados, nos dois temas, sem CSS novo.

## 2. Nome de mesa muito comprido no caixa

Em 1440 e 1920 px, com a linha selecionada, um nome sem espaços ainda quebra na última letra.

- Onde: `resources/css/cashier.css`.
- Pronto quando: a cena `long-text` do caixa (`tests/e2e/screens/cashier.json`) fica legível nas seis larguras e a matriz continua verde.

## 3. Encerrar as sessões ao redefinir a senha

Trocar a senha de uma pessoa da equipe não derruba quem já entrou com a antiga.

- Onde: `app/Services/Manage/HouseService.php` e o middleware `auth.session` do Laravel.
- Pronto quando: um teste entra, a gerência troca a senha e o toque seguinte cai no login. Combine numa issue antes: é mudança de regra.

## 4. Botão de tema

A tela segue o tema do aparelho. Na cozinha, às vezes convém fixar um.

- Onde: `resources/css/tokens.css` e `resources/js/app.js`.
- Pronto quando: a escolha vale por aparelho, sobrevive a recarregar e respeita a CSP, sem script solto na página.

## 5. Ler o QR de volta num navegador que consiga

`tests/e2e/qr.spec.ts` se pula sem `BarcodeDetector`, que os navegadores do CI não têm. A prova que roda compara cada etiqueta módulo a módulo.

- Pronto quando: o teste lê a etiqueta de verdade em pelo menos um motor, sem dependência pesada, ou a issue registra por que não dá.
