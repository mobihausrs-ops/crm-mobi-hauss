# ESTADO DO PROJETO — CRM Mobi Hauss

Atualizado ao fim da **Etapa 1 (Base)**, em 07/12/2026. Este arquivo é o único contexto que a próxima etapa recebe.

## Stack e regras fixas
- PHP 8.1+ (testado em 8.3), sem framework e sem Composer; MySQL/MariaDB InnoDB utf8mb4; PDO com prepared statements.
- Front: HTML + Bootstrap 5.3.9 + Bootstrap Icons 1.13.2 + JavaScript puro; SortableJS 1.15.7. Tudo via CDN jsDelivr com SRI. Sem Node e sem build.
- Hospedagem: Hostinger Business (LiteSpeed). Subdomínio crm.mobihauss.com.br; cópia de testes crm-teste.mobihauss.com.br com banco separado.
- Datas gravadas em UTC (a conexão PDO roda `SET time_zone = '+00:00'`). A exibição usa `data_br()` no fuso configurado (padrão America/Sao_Paulo).
- Segredos só em `app/config.php`, que o instalador gera e que nunca vai para o Git.

## Estrutura de pastas
- `public_html/`: raiz web
  - `index.php`: roteador
  - `install.php`
  - `caminho_app.php`: define onde fica `app/`
  - `.htaccess`
  - `robots.txt`
  - `assets/css/app.css` e `assets/js/app.js`
- `app/`: fora da pasta pública
  - `bootstrap.php`
  - `config.php`: gerado pelo instalador
  - `config.exemplo.php`
  - `src/Core`, `src/Repository`, `src/Service`, `src/Controller`
  - `views/`
  - `cron/`
  - `migrations/`
  - `storage/`: logs, sessões, cache, `instalado.lock`
- O autoload procura a classe em `src/Core`, `src/Repository`, `src/Service` e `src/Controller`, por esta ordem. Não há namespaces.

## Classes criadas
- **Core:**
  - Config, Db (PDO singleton: `q`, `linha`, `todas`, `valor`, `transacao`)
  - Sessao (cookie HttpOnly, Secure e SameSite=Lax; expira com 8 h sem uso)
  - Auth: login, logout, "lembrar de mim" com seletor e validador que giram a cada uso, bloqueio de 15 min após 5 erros, troca de senha que derruba as outras sessões
  - Csrf (campo `_csrf` ou cabeçalho `X-CSRF-Token`), LimiteTentativas (por hash do IP)
  - Acesso, View (layout + partials), Flash, Log, Auditoria
  - Senha (regras: 8+ caracteres, maiúscula, minúscula e número)
  - Requisicao, Resposta (cabeçalhos de segurança e CSP com nonce, sem `unsafe-inline`), Roteador
  - `helpers.php`: `h`, `url`, `asset`, `data_br`, `moeda`, `redirecionar`, `post_texto`, `post_int`, `post_bool`, `cookie_seguro`, `cdn_base`, `encerrar_resposta`
- **Filtro central de acesso (`Acesso`):**
  - `Acesso::escopoLeads('o')`, `escopoConversas('c')` e `escopoTarefas('t')` devolvem `[sqlWhere, params]`.
  - O gestor vê tudo; o vendedor vê só os registros com o próprio ID.
  - `Acesso::podeVerFinanceiro()` libera investimento, custo por venda e ROAS só para o gestor.
  - `Acesso::exigirGestor()` responde 403 em HTML ou em JSON.
- **Repository:** UsuarioRepository, LembrarRepository, SenhaTokenRepository, ConfiguracaoRepository, FunilRepository, EtapaRepository, ListaRepository.
- **Service:**
  - Mailer: SMTP por socket na porta 465 (SSL) ou 587 (STARTTLS). Também tem os modos `mail` e `log`; o `log` grava em `storage/logs/emails.log` e serve só para teste.
  - Migrador: aplica migrations, respeitando aspas e comentários, com trava `GET_LOCK`.
  - FunilService: cria funil com as etapas padrão; regras para desativar funil e etapa.
- **Controller:** AuthController, PaginaController, ConfiguracoesController, UsuariosController.

## Rotas
- **Públicas:** GET/POST `/login`, GET/POST `/esqueci-senha`, GET/POST `/redefinir-senha?token=`.
- **Com login:**
  - POST `/sair`
  - GET `/`: Início, com cartões zerados
  - GET/POST `/conta/senha`
  - **"Em breve":** `/conversas`, `/kanban`, `/leads`, `/tarefas`, `/painel/trafego`, `/painel/atendimento`
- **Só gestor:**
  - GET `/configuracoes?aba=funis|listas|horario|empresa`
  - POST `/configuracoes/funis/salvar` e `/configuracoes/etapas/salvar`
  - POST JSON `/configuracoes/etapas/ordenar` e `/configuracoes/listas/ordenar`
  - POST `/configuracoes/listas/salvar`, `/configuracoes/horario/salvar` e `/configuracoes/empresa/salvar`
  - GET `/usuarios`, `/usuarios/novo`, `/usuarios/{id}/editar`; POST `/usuarios/salvar`. Essas páginas estão prontas, mas ocultas no menu na v1.
- Todo POST exige CSRF; o próprio Roteador confere. Rotas JSON devolvem 401 ou 403 em JSON.

## Banco (migration 001_estrutura_inicial.sql)
Todas as tabelas de negócio têm `criado_em` e `atualizado_em`. A exclusão de leads é lógica (`excluido_em`).

**Acesso**
- `usuarios`: id, nome, email (único), senha_hash, perfil ENUM(gestor, vendedor), ativo, ultimo_login_em, tentativas_login, bloqueado_ate.
- Tabelas auxiliares criadas a mais nesta etapa:
  - `senha_tokens`: hash do token, expira_em, usado_em.
  - `lembrar_tokens`: seletor e validador_hash.
  - `tentativas_acesso`: acao, ip_hash e data.
  - `migrations`: controle do Migrador.

**Configuração e listas**
- `configuracoes`: chave, valor. Seeds:
  - `alerta_sem_atendimento_min` = 10
  - `fuso_horario` = America/Sao_Paulo
  - `horario_comercial` em JSON, `{"seg":["08:00","18:00"],...,"sab":null,"dom":null}`. Valor provisório: o gestor precisa confirmar.
  - `empresa_nome`, `empresa_cnpj`, `empresa_whatsapp`, `empresa_email`, `empresa_endereco`, `empresa_cidade`, `empresa_uf`
- `listas`: id, tipo, valor, ordem, ativo, margem_percentual (só no tipo linha).
  - Tipos com seed (56 itens): linha, tipo_produto, situacao_imovel, faixa_orcamento, motivo_perda, motivo_nao_qualificado, origem, tipo_anotacao, motivo_cancelamento.

**Funis e etapas**
- `funis`: id, nome, tipo_produto_id (FK listas), ordem, ativo. Seeds: Planejados e Série.
- `etapas`: id, funil_id, nome, ordem, tipo ENUM(aberta, ganho, perdido, nao_qualificado, cancelado), cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado, ativa.
  - Seeds: 11 etapas em Planejados e 9 em Série, com os marcadores do documento.
  - A probabilidade vem 0, exceto na etapa ganho (100); o gestor preenche.
  - **Regra:** nada usa o nome da etapa, só o tipo e os marcadores.

**Contatos e oportunidades**
- `contatos`: whatsapp E.164 único, whatsapp_variante (indexada), contato_mesclado_em_id, email, cidade, uf, bairro, cep, endereco, aniversario, cliente_recorrente, consentimento_origem, observacoes, excluido_em.
- `oportunidades`: todos os campos do documento.
  - Inclui qualificado (null, 0 ou 1), valor_orcamento, valor_venda e data_venda.
  - Atribuição: campanha_id, conjunto_id, anuncio_id e ctwa_clid em VARCHAR, e atribuicao_tipo ENUM(ctwa, frase, manual, nenhuma).
  - Também venda_presencial, fechado_em, cancelado_em, motivo_cancelamento_id e excluido_em.
  - Índices em etapa, vendedor, criado_em, anuncio_id, data_venda e atualizado_em.
- `oportunidade_ambientes`
- `propostas`: versão única por oportunidade; status rascunho, enviada, aceita, recusada ou substituida.
- `toques_anuncio`

**Agenda e pós-venda**
- `compromissos`: tipo, inicio, fim, responsavel (FK usuarios), status ENUM(agendado, realizado, nao_compareceu, cancelado).
- `pedidos`: numero único, status contrato, em_producao, pronto, entregue, montado ou concluido; nps.
- `assistencias`

**Histórico, tarefas e metas**
- `historico_etapas`, `anotacoes` (tipo_id → listas), `tarefas` (origem manual ou automatica).
- `metas`: mes 'YYYY-MM', usuario_id (null = meta da loja). A coluna gerada `usuario_chave` garante uma meta por mês e usuário.

**WhatsApp**
- `conversas`
- `mensagens`: wamid único.
- `referrals`

**Meta Marketing API**
- `meta_campanhas`, `meta_conjuntos`, `meta_anuncios`: id da Meta em VARCHAR(32), com linha_id e frase_inicial.
- `meta_insights_diarios`: PK (data, nivel, objeto_id); a data é a data local da conta de anúncios.

**Conversões, webhook e auditoria**
- `eventos_conversao`: event_id único.
- `webhook_log`
- `auditoria`

**Chaves estrangeiras (ON DELETE)**
- CASCADE: filhos de contato e de oportunidade. Isso permite o apagamento LGPD da Etapa 2.
- SET NULL: listas e usuários.
- RESTRICT: funis e etapas.

## Crons
- `app/cron/migrate.php`: aplica migrations pendentes. Uso pela linha de comando: `php .../app/cron/migrate.php`. Ainda não precisa ficar agendado.
- Nenhum cron fixo nesta etapa. O `run.php`, rodando a cada 5 min, entra na Etapa 3.

## Configurações necessárias (`app/config.php`)
- `app.url`, `app.chave` (gerada), `app.cdn`, `app.debug` (false em produção).
- `db.*`: host, porta, nome, usuario, senha.
- `email.*`: modo smtp, smtp.hostinger.com, porta 465. Conta definida pela usuária: **financeiro@mobihauss.com.br** (smtp_usuario e remetente). A senha (smtp_senha) a usuária digita direto no `app/config.php` pelo Gerenciador de arquivos do hPanel; sem ela a recuperação de senha não envia e-mail.

## Instalação
1. Subir `app/` ao lado de `public_html/`, fora da pasta pública. Se a pasta do subdomínio for outra, ajustar `public_html/caminho_app.php`.
2. Criar um banco MySQL vazio no hPanel.
3. Abrir `/install.php`. Ele testa o PHP e as extensões e pede a chave de instalação, que está em `app/storage/instalacao.chave` e se lê pelo Gerenciador de arquivos. Depois pede o banco, a URL e o gestor.
4. O instalador grava `config.php`, roda as migrations, cria o gestor e se bloqueia com `instalado.lock`.
5. Apagar `install.php` em seguida.

## Testes da etapa (cópia local: Apache + MariaDB 10.11 + HTTPS)
Todos os testes mínimos passaram:
- instalação do zero
- login certo e errado
- bloqueio após 5 erros, inclusive com requisições em paralelo
- recuperação de senha com link de uso único e validade de 1 h
- CSRF recusando POST sem token
- edição de etapas e listas, arrastando e com as setas
- `/app/config.php`, `/caminho_app.php` e `/.htaccess` respondendo 403

A interface foi conferida em 390x844, 1366x768 e 1366x625: sem rolagem lateral, alvos de 44px, campos com fonte de 16px, axe sem violações de contraste no layout e console sem erros. Os prints estão em `crm-etapa1/testes/` (pasta do projeto).

## Pendências
- **Usuária:**
  - Digitar a senha do e-mail financeiro@mobihauss.com.br em `app/config.php` (campo smtp_senha) e conferir smtp_usuario e remetente com esse e-mail.
  - Confirmar o horário comercial e as probabilidades das etapas em Configurações.
  - Informar a cidade e a área atendida e o e-mail do gestor (ficha do projeto).
- **Publicação (Etapa 8, ou quando for pedida), skill 11:**
  - Conferir o `.htaccess` no LiteSpeed da Hostinger, porque o teste foi feito no Apache.
  - Confirmar que a pasta do subdomínio deixa `app/` fora de qualquer `public_html`.
  - Conferir os hashes SRI contra o jsDelivr real.
  - Testar o SMTP real.
- **Melhorias aceitas, de baixo impacto:**
  - Interruptores com 20 px de altura; o rótulo clicável e a linha têm 44 px.
  - O foco do X do menu do celular aparece cinza, não laranja.
  - Tab "morto" no modal, que é o comportamento padrão do Bootstrap.
  - `ConfiguracoesController` com cerca de 350 linhas: separar quando crescer.
- **Etapa 2:** usar `Acesso::escopoLeads()` em toda consulta de oportunidades e criar o gancho `Eventos::aoMudarEtapa`.
