# tapcheck: objetivo

Pedido do dono (23/12/2026): "Comanda por QR code com pagamento na mesa". O pedido completo está em `../programa/pedidos/tapcheck.md` e vale mais que este documento.

## Para quem é

- **Quem senta à mesa** de um bar ou restaurante e quer pedir e pagar pelo celular, sem instalar nada e sem esperar a conta.
- **O salão**: garçom, cozinha, bar e caixa de uma casa só, cada um com a tela do seu trabalho.
- **Quem instala**: uma pessoa que sabe subir um projeto Laravel e quer um sistema de comanda que dá para ler e mudar.

## O que a pessoa consegue quando estiver pronto

1. O garçom abre a mesa e recebe um código de 4 dígitos.
2. Quem está na mesa lê o QR, vê o cardápio no navegador, informa o código e um apelido, escolhe itens com opções e envia o pedido.
3. A cozinha e o bar recebem, cada um, só as suas linhas. Marcam "preparando" e "pronto". O garçom vê o que está pronto e marca "entregue".
4. O cliente acompanha cada item no celular e vê a conta da mesa.
5. Cada pessoa paga pelo celular com Pix: tudo, só os seus itens, ou uma parte igual. Dois celulares pagando ao mesmo tempo nunca cobram a mesma coisa duas vezes e nenhum item fica de fora.
6. Quando a conta zera, a comanda fecha sozinha, o recibo ganha o carimbo "PAGO" e a mesa volta a ficar livre.
7. O caixa recebe em dinheiro ou maquininha pelo mesmo caminho, estorna, cancela item e faz o fechamento do dia.
8. O gerente cuida de mesas (com a folha de QR), cardápio, opções, estações e equipe.

O pagamento da v1 é **simulado**, atrás da mesma interface que um provedor real de Pix usaria: cobrança com referência, aviso assinado, consulta, cancelamento e estorno.

## Critérios de aceite

Cada um é conferido com sim ou não. A prova (comando ou evidência) vai para `docs/validacao.md`.

### Cliente no celular

1. Abrir o endereço do QR de uma mesa num navegador limpo, em 375 px, mostra o cardápio com categorias, itens, preços e os esgotados marcados, sem login e sem instalar nada.
2. Sem comanda aberta pelo salão, dá para ver o cardápio e não dá para pedir: a tela manda chamar o garçom e o servidor recusa o pedido.
3. Com a comanda aberta, quem informa o código certo e um apelido entra. Código errado não entra. Oito erros seguidos bloqueiam a entrada daquela comanda até o garçom gerar outro código. Mais de 5 tentativas por minuto do mesmo endereço recebem 429.
4. Um aparelho que entrou numa comanda não consegue ver, pedir nem pagar outra, nem trocando identificador na URL nem no corpo da requisição. Depois que a comanda fecha, ou que o garçom remove o aparelho, ele não pede mais.
5. Opções são conferidas no servidor: grupo obrigatório sem escolha, escolha acima do máximo e opção de outro item são recusados. O preço da unidade é o do banco (item mais opções), nunca um valor vindo do navegador.
6. Enviar o pedido cria uma linha por unidade, cada uma na estação certa. Toque duplo ou reenvio com o mesmo token não cria pedido repetido.
7. Item esgotado aparece marcado no cardápio e é recusado no servidor. Pedido que traz um esgotado não cria nada e diz qual é.
8. O cliente vê cada item com a situação (recebido, preparando, pronto, entregue, cancelado), e a mudança feita na estação aparece no celular em até 5 s, sem recarregar.
9. A conta mostra total, pago, em pagamento e o que falta, e os quatro batem com a soma das unidades.

### Pagamento e divisão

10. Pagar tudo: com o Pix simulado aprovado, a comanda fecha sozinha, o recibo mostra o carimbo "PAGO" e a mesa volta a livre.
11. Por item: a pessoa marca unidades e paga exatamente a soma delas. Unidade paga ou em pagamento por outro aparelho não pode ser marcada, e o servidor recusa se for enviada.
12. Por igual: dividir R$ 100,00 em 3 gera 33,34, 33,33 e 33,33. Para qualquer valor e N de 2 a 20, a soma das partes é o valor dividido e a diferença entre duas partes é de no máximo 1 centavo. Cada aparelho paga uma parte.
13. Quarenta processos tentando pagar a mesma unidade e a mesma parte ao mesmo tempo geram um pagamento só de cada.
14. Quarenta processos pedindo, dividindo, pagando (com aprovação e com recusa), repetindo aviso e fechando a mesma comanda terminam com: soma dos pagamentos aprovados igual à soma das unidades não canceladas; todo pagamento vivo cobrindo exatamente o que cobrou; nenhuma comanda fechada com unidade sem pagamento; nenhuma unidade presa em pagamento que falhou. Em SQLite e PostgreSQL nesta máquina, e em MySQL no CI.
15. Contraprova: a mesma corrida, com a trava trocada por "ler, decidir e gravar", falha.
16. Pedido que entra enquanto alguém paga "tudo": a comanda não fecha, o item novo aparece como falta para todos e a tela de quem pagou mostra o restante.
17. Aviso do provedor com assinatura errada ou vencida recebe 401 e nada muda. Aviso repetido aplica uma vez. Aviso fora de ordem termina no estado certo, porque o estado é lido no provedor.
18. Pix recusado, vencido ou cancelado pela pessoa devolve as unidades e partes para outro pagar. Pagamento vencido só libera depois que o provedor confirma o cancelamento. Com o provedor fora do ar, nada é liberado e nada é cobrado de novo.
19. Cobrança criada no provedor cuja resposta se perdeu é achada pela referência. Não nasce uma segunda cobrança.
20. Aprovação que chega para um pagamento já encerrado é estornada sozinha e fica registrada. Em nenhum momento o pago passa do total.
21. Todo dinheiro é inteiro em centavos: colunas terminadas em `_cents`, nenhum `float` no caminho do dinheiro (teste de arquitetura) e o banco recusa valor negativo.

### Cozinha e bar

22. Um pedido com item de cozinha e de bar aparece dividido: cada estação vê só as suas linhas, com mesa, apelido, opções, observação e tempo de espera.
23. "Começar" e "Pronto" mudam a situação uma vez só, mesmo com dois toques ou duas telas abertas. O que ficou pronto aparece para o garçom em "Para levar".
24. A estação marca um item como esgotado e a marca aparece no cardápio do cliente em até 5 s.

### Garçom

25. O garçom abre uma mesa livre e vê o código, gera outro código, remove um aparelho, lança pedido pela mesa, marca entregue e cancela item não pago, com motivo. Uma mesa nunca tem duas comandas abertas, mesmo com dois garçons tocando ao mesmo tempo.

### Caixa

26. O caixa vê as comandas abertas com total, pago e falta. Recebe em dinheiro ou maquininha (tudo, itens ou parte) pelo mesmo caminho do Pix. Estorna um pagamento aprovado, e o que ele cobria volta a ficar em aberto. Fecha comanda sem saldo.
27. Cancelar item: livre, cancela e o total cai. Em pagamento ou pago, é recusado com o motivo. Dentro de uma divisão, as partes em aberto são recalculadas e a soma continua batendo.
28. Fechamento do dia: é recusado enquanto houver comanda aberta ou pagamento pendente, e a tela lista quais. Gera totais por meio de pagamento, estornos, número de comandas, itens vendidos e cancelados. O total por meio é igual à soma dos pagamentos aprovados das comandas do fechamento, que é igual à soma dos totais delas. Dois caixas fechando juntos geram um fechamento só. Exporta CSV.

### Gerência

29. O gerente cria, edita e arquiva mesa, categoria, item, grupo de opções, opção, estação e pessoa da equipe. A folha de QR traz uma etiqueta por mesa, e o QR lido de volta é o endereço da mesa. Trocar o QR de uma mesa invalida o antigo.
30. Cada rota da equipe recusa quem não tem o papel, e recusa o cliente. Cada rota do cliente exige aparelho dentro de comanda aberta (o recibo, dentro da comanda dele).

### Qualidade

31. Apelido e observação com HTML aparecem como texto nas telas da cozinha, do salão e do caixa. Nenhuma violação de CSP no console, com `script-src` sem `unsafe-eval` nem `unsafe-inline`.
32. Telas conferidas em 375, 768 e 1440 px: cliente (cardápio, opções, comanda, conta, pagamento, recibo), estação, salão, caixa e fechamento. Com os estados vazio, carregando, erro, sucesso, texto longo e muitos dados. Sem rolagem horizontal, com contraste AA, uso por teclado e `prefers-reduced-motion`.
33. Enquanto o provedor for o simulado, a faixa "pagamento simulado" aparece em toda tela de pagamento e no recibo.
34. Numa pasta limpa, seguindo só o README, a pessoa instala, carrega os dados de exemplo e percorre: abrir mesa, pedir em dois aparelhos, cozinha, pagar dividido e fechamento do dia.
35. `composer check`, `composer corrida`, `composer corrida:pg` e `npm run e2e` passam nesta máquina. O CI roda em SQLite, PostgreSQL 18 e MySQL 8.4.
36. O repositório tem licença MIT, README em português e versão curta em inglês, guia de contribuição, código de conduta, política de segurança, modelos de issue e PR, CI, publicação da página com os dois jobs separados e `docs/primeiras-tarefas.md`. Nenhum arquivo traz caminho pessoal, e-mail do dono ou segredo.
37. `site/` mostra o produto na primeira dobra, com prints e vídeo gravados do produto rodando.

## Fora da v1

Próximas versões:

- Taxa de serviço (10%), gorjeta, couvert, desconto e cortesia. As unidades já guardam o próprio preço, então a taxa entra por unidade sem mudar o modelo.
- Dividir um item entre pessoas (a pizza de três). Na v1, quem divide item usa a divisão por igual.
- Provedor real de Pix e cartão no celular. A interface está pronta; a v1 só traz o simulado.
- Estorno depois que a comanda fechou, troco, sangria e abertura de caixa.
- Fotos dos itens, esgotar uma opção, estoque por quantidade.
- Chamar o garçom, transferir ou juntar mesas, pedido para viagem.
- WebSocket no lugar da consulta periódica.
- Impressora térmica e nota fiscal.

Fora de escopo: vários restaurantes na mesma instalação, reservas e fila de espera, entrega, aplicativo nativo, uso sem internet.

## O que depende de terceiros ou do dono

- **Celular de verdade lendo o QR**: exige abrir este Mac para a rede local, e as regras do programa só permitem `127.0.0.1`. Aqui a tela do cliente é conferida no Chrome com emulação de aparelho em 375 px, e o QR é lido de volta por código. O teste com celular fica como roteiro curto para o dono.
- **MySQL**: não existe neste Mac. Só é dado como provado depois que o CI rodar.
- **Publicar** no GitHub e no Pages: é do dono.
- **Cobrança real**: nenhuma na v1. Um provedor real exige conta e chaves do dono.
