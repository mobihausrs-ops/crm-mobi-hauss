#!/bin/bash
# uso: bash pub30.sh crm-teste|crm [voltar]
set -u
ALVO="$1"; ACAO="${2:-publicar}"
C=510f51d7cfe7047375d31aead705f170d2763d0f
B=/home/u143881669/domains/mobihauss.com.br/public_html
BK="$B/$ALVO-app/backups/pr30-melhorias-2026-12-13"
destino() { case "$1" in app/*) echo "$B/$ALVO-app/$1";; public_html/*) echo "$B/$ALVO/${1#public_html/}";; esac; }
LISTA="$BK/novos.sha256"
if [ "$ACAO" = voltar ]; then
  while read -r s f; do d=$(destino "$f"); if [ -f "$BK/$f" ]; then cp -p "$BK/$f" "$d"; else rm -f "$d"; fi; echo "voltou $f"; done < "$LISTA"; exit 0
fi
mkdir -p "$BK" "$BK/novos"
cat > "$LISTA" <<'FIM'
1bcf31b10be0b7b2bb4f9fb4099824d14a11e49d5020e8c111eb11fd8af2fb0f app/migrations/018_indice_pedidos.sql
ed68d2ae4553587095404699cf014b6df6d558f9579d9af1ac941e027cc484a0 app/src/Controller/AgendaController.php
6fd4ed068a88265042c38d07893a95388ca3ab630cbd3bc2393b4b333c09235d app/src/Controller/OportunidadesController.php
e83893e0f4b0fe9059055e633a722d6b25d55c3d04145ea55862fc44fdeecd63 app/src/Controller/TarefasController.php
6b5c88d48fb3b36293c63597cf62d87f250e8dcf0d1dffde83f8a313c5ec66be app/src/Repository/CompromissoRepository.php
11bd94adc2cebb54af61621a6beaa56f545c6aa6be25498892ddeea5888b9123 app/src/Service/OportunidadeService.php
697ce0565485b5c3ae0ce0f778bd68b71b1ef09d8cfe36996520c261cd60feb2 app/src/Service/PosVenda.php
f1f98cd7cce9e1445181d372e2e8309b047b002fc5445bd744514086484e149c app/views/agenda/index.php
4e940b16a263137fdfb503274382655a290d92322a4443af58563df7994f3ec5 app/views/agenda/item.php
5eac72486c3a857caa51a2f106e131fface614ca5bead8a966ee8ae2338bb07c public_html/assets/css/app.css
e8e142879aed5fedeed5a129919781f8999e7f22250729de7a69e883083ebe4d public_html/assets/js/oportunidades.js
FIM
cat > "$BK/antigos.sha256" <<'FIM'
9dbc15e3985ce90ddf9fc09fe8f38118a99ee7651e97c8f295dc3c00c0728c35 app/src/Controller/AgendaController.php
8e6edecbf2c92a387fa54af88762c3d75c73b2e370cecdc42faf4dbd52f0e385 app/src/Controller/OportunidadesController.php
c53e7d4a9d81ebcc70f3c1e0ad647185b08044b44e6a8d277afe8968109b7c35 app/src/Controller/TarefasController.php
f954efc9c54fe21b231f6bc4a5ff96ac851fdfc7c7d724d519c182cdf11d9c44 app/src/Repository/CompromissoRepository.php
468a74e8e937e3fb6267e6dc335c95fb4f91aba66ca1a9e9cda999d9d93c7d8b app/src/Service/OportunidadeService.php
876e5ed6ca5af363d01ced8a37334b622e3f35ce714c156b79cf578984029fe3 app/src/Service/PosVenda.php
f37f37166058f5562d227a12f5efa579e8c660730b0193dfd5b73f0244b3b4a3 app/views/agenda/index.php
06db0d4b82e0e759602524bcc24f1e0b6a0e0211537b00fd28d3d7c94f44ffa3 app/views/agenda/item.php
e9b42196292751752db1053f18c790aab629ee55947037088f009dbad83c460c public_html/assets/css/app.css
e8f0e3a451f7c89a6913b6c4d62ee6aa82a01198e5f3cebc69c64ce9f9d8ad53 public_html/assets/js/oportunidades.js
FIM
erro=0
while read -r s f; do d=$(destino "$f"); a=$(sha256sum "$d" | cut -c1-64); [ "$a" = "$s" ] && echo "ar ok $f" || { echo "AR DIFERENTE $f"; erro=1; }; done < "$BK/antigos.sha256"
for f in app/migrations/018_indice_pedidos.sql; do [ -e "$(destino $f)" ] && { echo "JA EXISTE $f"; erro=1; }; done
[ $erro = 0 ] || { echo "PAROU: servidor diferente do esperado"; exit 1; }
while read -r s f; do mkdir -p "$BK/novos/$(dirname $f)"; curl -fsS -o "$BK/novos/$f" "https://raw.githubusercontent.com/mobihausrs-ops/crm-mobi-hauss/$C/$f" || erro=1; a=$(sha256sum "$BK/novos/$f" | cut -c1-64); [ "$a" = "$s" ] && echo "baixado ok $f" || { echo "SHA ERRADO $f"; erro=1; }; case "$f" in *.php) php -l "$BK/novos/$f" >/dev/null || { echo "SINTAXE $f"; erro=1; };; esac; done < "$LISTA"
[ $erro = 0 ] || { echo "PAROU: download"; exit 1; }
while read -r s f; do mkdir -p "$BK/$(dirname $f)"; cp -p "$(destino $f)" "$BK/$f"; done < "$BK/antigos.sha256"
(cd "$BK" && while read -r s f; do echo "$s  $f"; done < antigos.sha256 | sha256sum -c --quiet) && echo "backup ok" || { echo "PAROU: backup"; exit 1; }
while read -r s f; do d=$(destino "$f"); if [ -f "$d" ]; then cat "$BK/novos/$f" > "$d"; else cp "$BK/novos/$f" "$d"; chmod 644 "$d"; fi; done < "$LISTA"
while read -r s f; do a=$(sha256sum "$(destino $f)" | cut -c1-64); [ "$a" = "$s" ] && echo "no ar ok $f" || { echo "NO AR ERRADO $f"; erro=1; }; done < "$LISTA"
[ $erro = 0 ] && echo "PUBLICADO $ALVO" || echo "ERRO: rode bash pub30.sh $ALVO voltar"
