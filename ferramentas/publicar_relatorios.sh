#!/bin/bash
# Publicação dos relatórios (28/12/2026). Uso: bash publicar_relatorios.sh crm-teste|crm [conferir|publicar|voltar PASTA]
# Baixa do GitHub o commit fbdb0a94f870eb968a84930cc56189ccb1edd4c5, confere o sha256 de cada arquivo, guarda backup dos substituídos e publica.
set -u
ALVO="${1:-}"; MODO="${2:-conferir}"
case "$ALVO" in crm-teste|crm) ;; *) echo "alvo inválido"; exit 2;; esac
BASE="$HOME/domains/mobihauss.com.br/public_html"
PUB="$BASE/$ALVO"; APP="$BASE/$ALVO-app/app"
RAW="https://raw.githubusercontent.com/mobihausrs-ops/crm-mobi-hauss/fbdb0a94f870eb968a84930cc56189ccb1edd4c5"
dest(){ case "$1" in app/*) echo "$APP/${1#app/}";; public_html/*) echo "$PUB/${1#public_html/}";; esac; }
declare -A ANTES=(
  [public_html/index.php]=ccd9417621d421e7a84134ed6a0d5cfe1205c4abf553504afdc8e87cc5ff6dd9
  [app/views/layout/app.php]=04d8e15dc0caa4d637f25022892fdec71727e258ae569354c9360173621f28f4
  [app/views/partials/head.php]=8015bb11b65b493b1f3535af0daf3190b5e586edeba4cb7e3edb3ab6efc68b06
)
ORDEM=(app/src/Service/RelatorioMes.php app/src/Service/RelatorioGestao.php app/src/Service/RelatorioComercial.php app/src/Controller/RelatoriosController.php app/views/relatorios/_kpi.php app/views/relatorios/_barra.php app/views/relatorios/layout.php app/views/relatorios/gestao.php app/views/relatorios/comercial.php public_html/assets/css/relatorios.css public_html/assets/js/relatorios.js app/views/partials/head.php app/views/layout/app.php public_html/index.php)
declare -A NOVO=(
  [app/src/Service/RelatorioMes.php]=d189042352ad9957d3d6abf236e98d0495b95127ef6ac8f9e6fc0a3bc62d9070
  [app/src/Service/RelatorioGestao.php]=d406a21f5de6003b4f72f2ba3af496b1ecad321a10fab76e1a5f75752b2a8142
  [app/src/Service/RelatorioComercial.php]=2c1bf8523bff3694cb3e9c743b6b91fcfb8e7b86da85443cb45b0daa8e4d2c42
  [app/src/Controller/RelatoriosController.php]=1a2266e2c3fcbce6c5ecdf7220bec440fec9f7bba03f0a8156414e6fc01f9d61
  [app/views/relatorios/_kpi.php]=25e197e3cde976588ebf0b604a7b6970b35ffaa606dfb9a68d969a2bdabbe507
  [app/views/relatorios/_barra.php]=119d06a06ca64108dee7558a3678b9ef300d8d7038ce67eb6e4875654edd776a
  [app/views/relatorios/layout.php]=f56ca64feb7d4a85beaf2ff373a8760e4c21143449080f4c89cd0d64457d82e4
  [app/views/relatorios/gestao.php]=7a371c8daac2b852e16aef6fed1051f6adb4f6d75fe9d93e4e07707883e9968c
  [app/views/relatorios/comercial.php]=57964cf7fc93cf758e7763d688b3a06c920b7d4814ebd548d139b2368dc6200f
  [public_html/assets/css/relatorios.css]=7107cb2f7ecafb2da15a581a5e40f8ebbb19ef03679268375ccad394c48895a9
  [public_html/assets/js/relatorios.js]=4dba07bef3eb07962321f0102cb1027106933fbd179ab01c1f677f32170eb521
  [app/views/partials/head.php]=7f7fc6a2f8414b2b450abbaeee2e2e506b3e4dbe498bb72b8c49a847db700389
  [app/views/layout/app.php]=35e188ad0aa641c4885e9cdf2744ac5fb38170ba59d04396fd0867314ddb9dc3
  [public_html/index.php]=b46e9ef7c42d1e00c0686c560abcf77ca8a6b73db60a97e748d93fd5b1b74667
)
if [ "$MODO" = "voltar" ]; then
  BK="${3:-}"; [ -d "$BK" ] || { echo "pasta de backup?"; exit 2; }
  for f in "${!ANTES[@]}"; do cp -p "$BK/$f" "$(dest "$f")" && echo "restaurado $f"; done
  echo "Arquivos novos (relatorios) podem ficar: sem as rotas no index.php ninguém chega neles."; exit 0
fi
erro=0
for f in "${!ANTES[@]}"; do d=$(dest "$f"); h=$(sha256sum "$d" 2>/dev/null | cut -d' ' -f1)
  if [ "$h" = "${ANTES[$f]}" ]; then echo "igual ao esperado: $f"; else echo "DIFERENTE: $f ($h)"; erro=1; fi; done
for f in "${ORDEM[@]}"; do [ -n "${ANTES[$f]:-}" ] && continue; [ -e "$(dest "$f")" ] && echo "JÁ EXISTE: $f"; done
[ "$MODO" = "conferir" ] && { echo "conferência terminada (erro=$erro)"; exit $erro; }
[ $erro -ne 0 ] && { echo "PARADO: o servidor mudou desde a versão testada."; exit 1; }
TMP=$(mktemp -d)
for f in "${ORDEM[@]}"; do mkdir -p "$TMP/$(dirname "$f")"
  curl -fsSL "$RAW/$f" -o "$TMP/$f" || { echo "falha ao baixar $f"; exit 1; }
  h=$(sha256sum "$TMP/$f" | cut -d' ' -f1); [ "$h" = "${NOVO[$f]}" ] || { echo "SHA ERRADO no download: $f"; exit 1; }; done
echo "downloads conferidos: ${#ORDEM[@]}"
for f in "${ORDEM[@]}"; do case "$f" in *.php) php -l "$TMP/$f" >/dev/null || { echo "sintaxe: $f"; exit 1; };; esac; done
BK="$BASE/$ALVO-app/backups/relatorios-$(date +%Y%m%d-%H%M%S)"
for f in "${!ANTES[@]}"; do mkdir -p "$BK/$(dirname "$f")"; cp -p "$(dest "$f")" "$BK/$f"; done
for f in "${!ANTES[@]}"; do [ "$(sha256sum "$BK/$f" | cut -d' ' -f1)" = "${ANTES[$f]}" ] || { echo "backup ruim $f"; exit 1; }; done
echo "backup: $BK"
for f in "${ORDEM[@]}"; do d=$(dest "$f"); mkdir -p "$(dirname "$d")"; cp "$TMP/$f" "$d"; chmod 644 "$d"
  [ "$(sha256sum "$d" | cut -d' ' -f1)" = "${NOVO[$f]}" ] && echo "publicado e conferido: $f" || { echo "CONFERÊNCIA FALHOU: $f"; exit 1; }; done
rm -rf "$TMP"
echo "PRONTO. Voltar atrás: bash publicar_relatorios.sh $ALVO voltar $BK"
