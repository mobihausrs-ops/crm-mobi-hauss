#!/bin/bash
# uso: bash pub25.sh crm-teste|crm [voltar]
set -u
ALVO="$1"; ACAO="${2:-publicar}"
C=4209875d9b0e7ad1834eca506daef4fa616b07ae
B=/home/u143881669/domains/mobihauss.com.br/public_html
BK="$B/$ALVO-app/backups/pr25-coexistencia-2026-12-13"
destino() { case "$1" in app/*) echo "$B/$ALVO-app/$1";; public_html/*) echo "$B/$ALVO/${1#public_html/}";; esac; }
LISTA="$BK/novos.sha256"
if [ "$ACAO" = voltar ]; then
  while read -r s f; do d=$(destino "$f"); if [ -f "$BK/$f" ]; then cp -p "$BK/$f" "$d"; else rm -f "$d"; fi; echo "voltou $f"; done < "$LISTA"; exit 0
fi
mkdir -p "$BK" "$BK/novos"
cat > "$LISTA" <<'EOF'
b2f8c345209b12a2d2cb568774b10e883994fb3336d672f68f09b3ebe3ac58aa app/src/Controller/ConfiguracoesController.php
fbd93dc61140b8c563160cb0995673ed3a5fec8448f4f18ba62355a154a42ccc app/src/Controller/WhatsappConfigController.php
5280a5802904ea2639143268032b2ff5c233db8774a48e2a14284e3c2f4e7827 app/src/Core/Resposta.php
653655af1d761583aadf7115c76ccd41113eba7e313b12c7d027e199279ee782 app/src/Service/GraphApi.php
0a667236483fda40dd0396b8631e20ec721dad2fc6e6a2417fd055029baae84c app/src/Service/WhatsappCoexistencia.php
5b17582573be3054e9be5c40a10cebcf6ec1e547fb758af967c2cb2d119e43e9 app/src/Service/WhatsappConfig.php
89e132770951757c0c28971b534f167428eec8b37783f29a4e2630b398296d19 app/views/configuracoes/aba_whatsapp.php
0c008b9c037a450e4e6da2d3179be0f09dde2762e0cfd764f0b6a06499539a80 public_html/assets/js/coexistencia.js
ccd9417621d421e7a84134ed6a0d5cfe1205c4abf553504afdc8e87cc5ff6dd9 public_html/index.php
EOF
cat > "$BK/antigos.sha256" <<'EOF'
c5365e01aeb0a24a3fbaf8b0513f51cb0f3540ffe01f1a0eebee3724c7cc6619 app/src/Controller/ConfiguracoesController.php
7fed468c1fbc5d34ec16765c2f0d2c1ff7e01c7c0426a51a49a13c30e833ce07 app/src/Controller/WhatsappConfigController.php
fd1525b4b01a0b4578004823c09ffecc5ddbd27930674214d0da393cd9f254dd app/src/Core/Resposta.php
2039352e4831c25957a67a7732585a10407b73b73f8ed432f06587036a2fa0b0 app/src/Service/GraphApi.php
e1487bcd0e4f637d49d8854530e9b6bc1ef41a0876c323775d2c9b0815dff756 app/src/Service/WhatsappConfig.php
e76d07abbc65863df8ef829bf9d9fbf7fd8bc5928642dcf16dbc34b1cdec094c app/views/configuracoes/aba_whatsapp.php
21833b819f8ce6ef3b07226e3278167cb0d59ddef623e6d5602cbf5c19755772 public_html/index.php
EOF
erro=0
# 1. no ar igual ao esperado (main anterior)?
while read -r s f; do d=$(destino "$f"); a=$(sha256sum "$d" | cut -c1-64); [ "$a" = "$s" ] && echo "ar ok $f" || { echo "AR DIFERENTE $f"; erro=1; }; done < "$BK/antigos.sha256"
for f in app/src/Service/WhatsappCoexistencia.php public_html/assets/js/coexistencia.js; do [ -e "$(destino $f)" ] && { echo "JA EXISTE $f"; erro=1; }; done
[ $erro = 0 ] || { echo "PAROU: servidor diferente do esperado"; exit 1; }
# 2. baixar e conferir
while read -r s f; do mkdir -p "$BK/novos/$(dirname $f)"; curl -fsS -o "$BK/novos/$f" "https://raw.githubusercontent.com/mobihausrs-ops/crm-mobi-hauss/$C/$f" || erro=1; a=$(sha256sum "$BK/novos/$f" | cut -c1-64); [ "$a" = "$s" ] && echo "baixado ok $f" || { echo "SHA ERRADO $f"; erro=1; }; case "$f" in *.php) php -l "$BK/novos/$f" >/dev/null || { echo "SINTAXE $f"; erro=1; };; esac; done < "$LISTA"
[ $erro = 0 ] || { echo "PAROU: download"; exit 1; }
# 3. backup
while read -r s f; do mkdir -p "$BK/$(dirname $f)"; cp -p "$(destino $f)" "$BK/$f"; done < "$BK/antigos.sha256"
(cd "$BK" && while read -r s f; do echo "$s  $f"; done < antigos.sha256 | sha256sum -c --quiet) && echo "backup ok" || { echo "PAROU: backup"; exit 1; }
# 4. gravar (servidor antes do navegador)
while read -r s f; do d=$(destino "$f"); if [ -f "$d" ]; then cat "$BK/novos/$f" > "$d"; else cp "$BK/novos/$f" "$d"; chmod 644 "$d"; fi; done < "$LISTA"
# 5. conferir no ar
while read -r s f; do a=$(sha256sum "$(destino $f)" | cut -c1-64); [ "$a" = "$s" ] && echo "no ar ok $f" || { echo "NO AR ERRADO $f"; erro=1; }; done < "$LISTA"
[ $erro = 0 ] && echo "PUBLICADO $ALVO" || echo "ERRO: rode bash pub25.sh $ALVO voltar"
