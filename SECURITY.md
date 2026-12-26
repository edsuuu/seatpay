# Segurança

## Avisar uma falha

Não abra issue pública. Use [Report a vulnerability](https://github.com/edsuuu/seatpay/security/advisories/new), na aba Security do repositório. Diga o que acontece, como repetir e o que alguém conseguiria fazer. Não inclua dado de cliente nem de equipe.

A resposta vem por ali. O projeto é mantido em tempo livre e não promete prazo.

## Versões

Só a versão mais nova da branch `main` recebe correção.

## O que mais interessa

- Um aparelho ver, pedir ou pagar numa comanda que não é a dele.
- Uma pessoa da equipe agir fora do próprio posto.
- Pagar duas vezes a mesma coisa, fechar a comanda com item sem pagamento ou devolver dinheiro duas vezes.
- Texto digitado por alguém virar código em outra tela ou fórmula na planilha do CSV.

## O que já se sabe

- O pagamento é simulado. O endereço do simulador aprova a cobrança para quem o tiver, de propósito.
- Redefinir a senha de alguém da equipe não encerra as sessões abertas dela. Desativar a pessoa encerra no toque seguinte.
- O `.env.example` vem com `APP_DEBUG=true`, para desenvolvimento. No ar, use `APP_DEBUG=false` e HTTPS.
- Atrás de proxy, sem `TRUSTED_PROXIES`, o limite de erros do código da mesa vale para a casa inteira.
- O banco não é cifrado: quem lê o arquivo ou uma cópia lê os pedidos e os apelidos.
