# Site mobihauss.com.br (páginas com o formulário de orçamento)

Cópia das páginas publicadas em `public_html/` do domínio mobihauss.com.br que receberam o formulário de orçamento
ligado ao CRM (13/12/2026): `index.html`, `casa/index.html`, `lojas/index.html`, `profissionais/index.html`,
`styles.css` (bloco "Formulário de orçamento" no fim) e `orcamento.js` (novo).

- O formulário envia para `https://crm.mobihauss.com.br/api/lead-site` (origens permitidas em Configurações > Padrões de venda).
- O texto do consentimento é o da versão `v1-2026-12` do CRM (`FormularioSite::TEXTO_CONSENTIMENTO`); se mudar o texto, mude a versão nos dois lugares.
- Os demais arquivos do site (imagens, `script.js`, `privacidade/`) não estão aqui e não foram alterados.
- As cópias antigas na raiz (`casa.html`, `lojas.html`, `profissionais.html`) não são linkadas pelo site e ficaram sem o formulário.
