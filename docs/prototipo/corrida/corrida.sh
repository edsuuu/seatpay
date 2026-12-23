#!/bin/sh
# uso: DSN=... ./corrida.sh 40   (rodar de dentro da pasta do protótipo)
N=${1:-40}
php proto.php setup || exit 1
LARGADA=$(php -r 'echo microtime(true) + 1.5;')
PIDS=""
i=0
while [ $i -lt $N ]; do php proto.php worker $i $LARGADA > "saida.$i.txt" 2>&1 & PIDS="$PIDS $!"; i=$((i+1)); done
for p in $PIDS; do wait $p; done
grep -L " fim$" saida.*.txt | head -3 | while read f; do echo "ERRO em $f:"; head -3 "$f"; done
echo "pedidos feitos: $(cat saida.*.txt | grep -o 'pedido=[0-9]' | wc -l | tr -d ' ') | por item recusados: $(cat saida.*.txt | grep -o 'itens=recusado' | wc -l | tr -d ' ') | avisos repetidos ignorados: $(cat saida.*.txt | grep -o "dup=0" | wc -l | tr -d " ") | pedidos depois de fechada: $(cat saida.*.txt | grep -o "pedido= " | wc -l | tr -d " ")"
php proto.php finish
php proto.php check
