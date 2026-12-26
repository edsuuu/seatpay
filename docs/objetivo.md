# seatpay: objetivo

Pedido do dono (23/12/2026): "Comanda por QR code com pagamento na mesa". O que foi pedido está inteiro neste documento: para quem é, o que a pessoa consegue e os critérios de aceite. O projeto faz parte de um programa, um conjunto de projetos com regras comuns; as que valem aqui estão em "Regras globais" do [plano](plano.md). O desenho visual segue uma ficha de design, resumida em "Direção visual" da [arquitetura](arquitetura.md).

## Para quem é

- **Quem senta à mesa** de um bar ou restaurante e quer pedir e pagar pelo celular, sem instalar nada e sem esperar a conta.
- **O salão**: garçom, cozinha, bar e caixa de uma casa só, cada um com a tela do seu trabalho.
- **Quem instala**: uma pessoa que sabe subir um projeto Laravel e quer um sistema de comanda que dá para ler e mudar.

## O que a pessoa consegue quando estiver pronto

1. O garçom abre a mesa e recebe um código de 4 dígitos.
2. Quem está na mesa lê o QR e abre a comanda da mesa no navegador, já com o cardápio. Informa o código e um apelido, escolhe itens com opções e envia o pedido.
3. A cozinha e o bar recebem, cada um, só as suas linhas. Marcam "preparando" e "pronto". O garçom vê o que está pronto e marca "entregue".
4. O cliente acompanha cada item na comanda, com a inicial de quem pediu, e vê no pé o canhoto de cada pessoa.
5. Cada pessoa paga pelo celular com Pix: o seu canhoto (os itens dela), um canhoto igual (a conta dividida por igual) ou a mesa toda. Dois celulares pagando ao mesmo tempo nunca cobram a mesma coisa duas vezes e nenhum item fica de fora.
6. Quando a conta zera, a comanda fecha sozinha, ganha o carimbo "pago" e a mesa volta a ficar livre.
7. O caixa recebe em dinheiro ou maquininha pelo mesmo caminho, estorna, cancela item, cancela um Pix que ficou parado no celular de alguém e faz o fechamento do dia.
8. O gerente cuida do cardápio (com opções e estações), das mesas (com a folha de QR), da equipe e vê os relatórios dos fechamentos.

O pagamento da v1 é **simulado**, atrás da mesma interface que um provedor real de Pix usaria: cobrança com referência, aviso assinado, consulta, cancelamento e estorno. Por isso a v1 serve para demonstração e estudo: com `APP_ENV=production` ela só sobe se `SEATPAY_DEMO=true` estiver escrito no ambiente.

## Critérios de aceite

Cada um é conferido com sim ou não. A prova (comando ou evidência) vai para `docs/validacao.md`.

### Cliente no celular

1. Abrir o endereço do QR de uma mesa num navegador limpo, de 320 px para cima, mostra a comanda da mesa com o cardápio: categorias, itens, preços e os esgotados marcados, sem login e sem instalar nada.
2. Sem comanda aberta pelo salão, dá para ver o cardápio e não dá para pedir: a tela manda chamar o garçom e o servidor recusa o pedido.
3. Com a comanda aberta, quem informa o código certo e um apelido entra. Código errado não entra. Apelido que já está na comanda é recusado, porque a inicial de cada pessoa marca os itens dela. Oito erros seguidos bloqueiam a entrada daquela comanda até o garçom gerar outro código. Mais de 5 **erros** por minuto na mesma comanda, vindos do mesmo endereço, recebem 429. Código certo nunca consome esse limite: oito pessoas no mesmo Wi-Fi entram em seguida, sem 429.
4. Um aparelho que entrou numa comanda não consegue ver, pedir nem pagar outra, nem trocando identificador na URL nem no corpo da requisição. Depois que a comanda fecha, ou que o garçom remove o aparelho, ele não pede mais. Remover um aparelho troca o código da mesa: o antigo não entra mais, e os outros aparelhos continuam.
5. Opções são conferidas no servidor: grupo obrigatório sem escolha, escolha acima do máximo e opção de outro item são recusados. O preço da unidade é o do banco (item mais opções), nunca um valor vindo do navegador.
6. Enviar o pedido cria uma linha por unidade, cada uma na estação certa. Toque duplo ou reenvio com o mesmo token não cria pedido repetido. Token repetido com conteúdo diferente é recusado com aviso, nunca devolvido como sucesso. Enviar o pedido enquanto outra requisição da mesma sessão do navegador está em curso (a consulta periódica ou outra aba) não traz de volta o carrinho já enviado nem o token antigo, e não desfaz a entrada do aparelho: o item posto depois chega à estação.
7. Item esgotado aparece marcado no cardápio e é recusado no servidor. Pedido que traz um esgotado não cria nada e diz qual é.
8. O cliente vê cada item com a inicial de quem pediu e a situação (recebido, preparando, pronto, entregue, cancelado), e a mudança feita na estação aparece no celular em até 5 s, sem recarregar.
9. A conta mostra total, pago, em andamento (pagamento ou estorno em curso) e o que falta, e os quatro batem com a soma das unidades. O pé da comanda traz um canhoto por pessoa, e a soma dos canhotos em aberto, com o canhoto da mesa (itens sem dono), é o que falta.

### Pagamento e divisão

10. Pagar a mesa toda: com o Pix simulado aprovado, a comanda fecha sozinha, mostra o carimbo "pago" e a mesa volta a livre.
11. Por item: cada unidade é de quem pediu, e a lançada pelo garçom nasce sem dono. Tocar numa unidade livre marca que ela é sua. O canhoto de cada pessoa soma as unidades dela, e ela paga exatamente essa soma. Unidade paga ou em pagamento não muda de dono nem entra em outro pagamento, e o servidor recusa se for enviada.
12. Por igual: dividir R$ 100,00 em 3 gera canhotos de 33,34, 33,33 e 33,33. Para N de 2 a 20 e qualquer valor de pelo menos N centavos, a soma das partes é o valor dividido, a diferença entre duas partes é de no máximo 1 centavo e nenhuma parte é zero. Valor menor que N centavos é recusado. Cada aparelho paga um canhoto.
13. Quarenta processos tentando pagar a mesma unidade e a mesma parte ao mesmo tempo geram um pagamento só de cada.
14. Quarenta processos pedindo, dividindo, pagando (com aprovação e com recusa), repetindo aviso e fechando a mesma comanda terminam com: soma dos pagamentos aprovados igual à soma das unidades não canceladas; todo pagamento vivo cobrindo exatamente o que cobrou; nenhuma comanda fechada com unidade sem pagamento; nenhuma unidade presa em pagamento que falhou. Provado em SQLite neste Mac. Em PostgreSQL, neste Mac pelo `composer race:pg`; se os binários não subirem a partir do PHP, o PostgreSQL fica para o CI. MySQL só no CI. O que só o CI prova fica escrito como não testado até ele rodar.
15. Contraprova: a mesma corrida, com a trava trocada por "ler, decidir e gravar", falha.
16. Pedido que entra enquanto alguém paga a mesa toda: a comanda não fecha, o item novo aparece como falta para todos e a tela de quem pagou mostra o restante.
17. Aviso do provedor com assinatura errada ou vencida recebe 401 e nada muda. Aviso repetido aplica uma vez. Aviso fora de ordem termina no estado certo, porque o estado é lido no provedor.
18. Pix recusado, vencido ou cancelado devolve as unidades e partes para outro pagar. Cancela quem iniciou ou o caixa (o celular de quem iniciou pode ter ficado sem bateria), pelo mesmo caminho: cancela no provedor e só libera depois da confirmação. Pagamento vencido também só libera depois que o provedor confirma o cancelamento. Com o provedor fora do ar, nada é liberado e nada é cobrado de novo.
19. Cobrança criada no provedor cuja resposta se perdeu é achada pela referência. Não nasce uma segunda cobrança.
20. Aprovação que chega para um pagamento já encerrado é estornada sozinha e fica registrada, mesmo que a comanda já tenha fechado e sem mexer nos itens. Se o provedor falhar no estorno, o estorno continua pendente no banco e é repetido até confirmar. Em nenhum momento o pago passa do total.
21. Todo dinheiro é inteiro em centavos: colunas terminadas em `_cents`, nenhum `float` no caminho do dinheiro (teste de arquitetura) e o banco recusa valor negativo, item ou unidade de preço zero e parte de valor zero.

### Cozinha e bar

22. Um pedido com item de cozinha e de bar aparece dividido: cada estação vê só as suas linhas, com mesa, apelido, opções, observação e tempo de espera.
23. "Começar" e "Pronto" mudam a situação uma vez só, mesmo com dois toques ou duas telas abertas. O que ficou pronto aparece para o garçom em "Para levar". Quem está logado numa estação não muda linha nem esgota item de outra, nem enviando o identificador direto pelo Livewire.
24. A estação marca um item como esgotado e a marca aparece no cardápio do cliente em até 5 s.

### Garçom

25. O garçom abre uma mesa livre e vê o código, gera outro código, remove um aparelho, lança pedido pela mesa (as unidades nascem sem dono), marca entregue e cancela item não pago, com motivo. Uma mesa nunca tem duas comandas abertas, mesmo com dois garçons tocando ao mesmo tempo.

### Caixa

26. O caixa vê as comandas abertas com total, pago e falta. Recebe em dinheiro ou maquininha (a mesa toda, um canhoto ou uma parte) pelo mesmo caminho do Pix. Estorna um pagamento aprovado: ele fica "em estorno", ainda segurando o que cobria e impedindo a comanda de fechar, e só depois que o provedor confirma a devolução o que ele cobria volta a ficar em aberto. Com o provedor fora do ar, continua em estorno e é repetido; a casa nunca devolve dinheiro de um pagamento que segue valendo, e nunca cobra de novo sem ter devolvido. Dois caixas estornando o mesmo pagamento geram um estorno só. Cancela um Pix pendente iniciado por um cliente (critério 18). Fecha comanda sem saldo.
27. Cancelar item: livre, cancela e o total cai. Em pagamento ou pago, é recusado com o motivo. Dentro de uma divisão, as partes em aberto são recalculadas e a soma continua batendo; parte que chegaria a zero é apagada, e divisão que fica sem itens é desfeita. Se o cancelamento zera o que falta e a comanda já tem pagamento aprovado, ela fecha sozinha, como no critério 10.
28. Fechamento do dia: é recusado enquanto houver comanda aberta, pagamento pendente ou estorno em curso, e a tela lista quais. Gera totais por meio de pagamento, estornos, número de comandas, itens vendidos e cancelados. O total por meio é igual à soma dos pagamentos aprovados das comandas do fechamento, que é igual à soma dos totais delas. Uma comanda só entra num fechamento depois de fechada, e em um só: fechar o dia ao mesmo tempo em que mesas abrem, pagam e fecham nunca põe comanda aberta no fechamento nem deixa comanda fechada fora de todos; a que abre ou fecha depois da marcação fica para o fechamento seguinte. Dois caixas fechando juntos geram um fechamento só. Exporta CSV, e texto vindo de pessoa (apelido, motivo) que comece por `=`, `+`, `-`, `@`, tabulação ou retorno de carro sai com apóstrofo na frente, para a planilha não ler como fórmula.

### Gerência

29. O gerente cria, edita e arquiva mesa, categoria, item, grupo de opções, opção, estação e pessoa da equipe, e vê os fechamentos já feitos. A folha de QR traz uma etiqueta por mesa, e o QR de cada etiqueta é o do endereço da mesa. Trocar o QR de uma mesa invalida o antigo.
30. Cada rota da equipe recusa quem não tem o papel, e recusa o cliente. Cada rota do cliente exige aparelho dentro de comanda aberta (o recibo, dentro da comanda dele). Cada pessoa da equipe cai direto na tela do seu posto; só o gerente troca de posto.

### Qualidade

31. Apelido e observação com HTML aparecem como texto nas telas da cozinha, do salão e do caixa. Nenhuma violação de CSP no console, com `script-src` sem `unsafe-eval` nem `unsafe-inline`.
32. Responsivo de 320 a 1920 px. Toda tela do produto (comanda do cliente em todos os estados, cozinha, salão, caixa, fechamento, gerência, login e simulador de Pix) e a página de `site/` têm teste no Playwright, no Chromium, no Firefox e no WebKit, a 320, 375, 768, 1024, 1440 e 1920 px, nos dois temas, com e sem `prefers-reduced-motion`, com os estados vazio, carregando, erro, sucesso, texto longo e muitos dados. Reprova: rolagem lateral da página, texto cortado ou sobreposto, alvo de toque menor que 24 px, diálogo inalcançável no celular, imagem quebrada, erro no console e contraste abaixo de AA, medido na tela com o axe. A única rolagem lateral aceita é a do trilho da cozinha, dentro da área dele, com nome acessível e teclado, sem a página rolar junto. O teste fica no repositório e roda inteiro no CI; neste Mac roda só o caso que mudou, no Chromium, mais um passe curto por motor. Uso por teclado conferido nos fluxos principais. Os prints olhados ficam em `docs/evidence/design/`.
33. Enquanto o provedor for o simulado, a faixa "pagamento simulado" aparece em todo canhoto em pagamento e no recibo. Com `APP_ENV=production` e o provedor simulado, a aplicação se recusa a subir e diz por quê, a não ser que `SEATPAY_DEMO=true` esteja no ambiente. O endereço da tela do simulador usa um identificador aleatório, não o número da cobrança.
34. Numa pasta limpa, seguindo só o README, a pessoa instala, carrega os dados de exemplo e percorre: abrir mesa, pedir em dois aparelhos, cozinha, pagar dividido e fechamento do dia.
35. Neste Mac passam, em chamadas separadas: `composer check`, `composer race`, `composer race:pg` (ou está escrito por que o PostgreSQL local não subiu), `composer release`, cada fluxo de navegador no Chromium, a matriz de telas de cada grupo no Chromium e a jornada no Firefox e no WebKit. O CI está preparado para SQLite, PostgreSQL 18, MySQL 8.4 e a matriz completa de navegador (três motores, seis larguras, dois temas, com e sem movimento reduzido). MySQL e a matriz completa só rodam no CI: o resultado, com o número da execução, fica em `docs/validacao.md`.
36. O repositório tem licença MIT, `NOTICE` com as licenças das fontes e dos ícones, README em português e versão curta em inglês, guia de contribuição, código de conduta, política de segurança, modelos de issue e PR, CI, publicação da página com os dois jobs separados e `docs/first-tasks.md`. Todo o código está em inglês e as ferramentas são PHP, com TypeScript só no Playwright: nenhum nome em português em pasta, arquivo, script, comando, configuração ou variável de ambiente, fora os documentos de nome fixado pelo programa. Nenhum arquivo traz caminho pessoal, e-mail do dono ou segredo.
37. `site/` tem a forma da ficha de design: na primeira dobra, uma comanda só, do tamanho de um celular, na parede vermelha, com a inicial de quem pediu em cada item e o pé rasgado em dois canhotos; dois links no canto; seções na ordem pedir pelo QR, dividir a conta, a cozinha e o trilho dela, o salão, o caixa e instalar; fecha com os dois canhotos carimbados e a conta em zero. Prints e vídeo são gravados do produto rodando. Sem JavaScript e com movimento reduzido o conteúdo continua legível, e há link para os limites conhecidos. A página passa na matriz do critério 32.

## Fora da v1

Próximas versões:

- Taxa de serviço (10%), gorjeta, couvert, desconto e cortesia. As unidades já guardam o próprio preço, então a taxa entra por unidade sem mudar o modelo. Item de R$ 0,00 (a água da casa) entra junto com a cortesia: na v1 todo item tem preço maior que zero.
- Dividir um item entre pessoas (a pizza de três). Na v1, quem divide item usa a divisão por igual.
- Provedor real de Pix e cartão no celular. A interface está pronta; a v1 só traz o simulado.
- Estorno pedido pelo caixa depois que a comanda fechou, troco, sangria e abertura de caixa. O estorno automático da aprovação tardia (critério 20) funciona com a comanda fechada.
- Fotos dos itens, esgotar uma opção, estoque por quantidade.
- Chamar o garçom, transferir ou juntar mesas, pedido para viagem.
- WebSocket no lugar da consulta periódica.
- Impressora térmica e nota fiscal.
- Botão para fixar o tema claro ou escuro numa tela. Na v1 o tema segue o sistema do aparelho.

Fora de escopo: vários restaurantes na mesma instalação, reservas e fila de espera, entrega, aplicativo nativo, uso sem internet.

## O que depende de terceiros ou do dono

- **Celular de verdade lendo o QR**: exige abrir este Mac para a rede local, e as regras do programa só permitem `127.0.0.1`. Aqui a tela do cliente é conferida no Playwright, de 320 px para cima. O QR da folha é conferido de dois jeitos: comparado módulo a módulo com o QR gerado para o endereço da mesa (Pest) e, quando o navegador do teste tiver `BarcodeDetector`, lido de volta por ele. Em 23/12/2026 essa API foi vista no Chrome instalado deste Mac; no Chromium do Playwright ainda não foi conferida. Onde ela não existir, a leitura é pulada com o motivo escrito. O teste com celular fica como roteiro curto para o dono.
- **MySQL e a matriz completa de navegador**: o MySQL não existe neste Mac, e a matriz inteira (três motores, seis larguras, dois temas, com e sem movimento reduzido) é pesada demais para um Mac sem ventoinha. Os dois rodam no CI, e o resultado está em `docs/validacao.md`. Desde a execução 51971349097, a suíte completa roda nos três bancos.
- **Publicar**: resolvido. O dono autorizou em 26/12/2026 o repositório público, e a página sai pelo GitHub Pages, com o `pages.yml`.
- **Cobrança real**: nenhuma na v1. Um provedor real exige conta e chaves do dono. Sem ele, a v1 em produção só sobe em modo de demonstração (critério 33).
- **A ficha de design**: foi escrita por outro time e não está no repositório. O que ela fixa e o que este projeto acrescentou estão em "Direção visual" de `docs/arquitetura.md`.
