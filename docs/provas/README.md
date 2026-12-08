# Provas dos testes: Etapa 8, Etapa 9 e migrations em MySQL/MariaDB

Resumo das provas dos testes feitos antes da release v1.0.0 (commit `2e0901e`). Os números vêm dos relatórios de cada teste, registrados em `ESTADO_DO_PROJETO.md` (seções "Testes da Etapa 8" em diante). Os arquivos completos de prova (txt, prints e scripts, sem senhas) ficam na pasta de arquivos do projeto, fora do repositório, nos caminhos citados abaixo (`crm-etapa8/...` e `crm-etapa9/...`).

Regras que valem para todos os testes:
- Feitos na cópia local (Apache + MariaDB 10.11 com HTTPS, e nos testes de banco também MySQL 8.0.46 e MariaDB 10.6.28 em contêiner). Nada foi testado na Hostinger nem no LiteSpeed, e nada foi enviado à Meta de verdade (as APIs da Meta foram simuladas em 127.0.0.1).
- Larguras de tela: 390x844, 1366x768 e 1366x625.
- Ordem de cada entrega: construção (skills 10 e 07), revisão de código (02), teste independente (08) e portão de entrega (09).
- Todas as datas são de 08/12/2026 (horário de Brasília).

## Etapa 8: backup, Saúde do sistema, agendador e segurança

- Data: 08/12/2026. Merge: PR 8, commit `548583f`.
- O que foi testado e o resultado:
  - Backup e restauração (`crm-etapa8/testes/item3/`): backup duas vezes no mesmo dia e dois ao mesmo tempo, rotação, restauração em banco separado com contagem e CHECKSUM TABLE (37 de 38 tabelas iguais; a 38ª difere só nas 3 chaves `backup_*` gravadas depois do retrato), casos-limite (emoji, aspas, `\0`, BLOB, BIT, DECIMAL, DOUBLE, coluna gerada) e tabela de 150 MB com `memory_limit` de 64 MB. Passou.
  - Revisão de segurança (02, `crm-etapa8/seguranca/`): nenhum Crítico; 2 Importantes corrigidos. Vendedor sem acesso a dados de outro vendedor por URL, id trocado e JSON (404 em todos), XSS em 11 campos sem execução, webhook 403 sem assinatura e 413 acima de 3 MB, CSRF 403, sessão regenerada no login, bloqueio na 5ª senha errada. Passou.
  - Teste independente (08, `crm-etapa8/testes/teste08/`): **aprovado com ressalvas (só Melhorias)**. 126 telas de gestor e vendedor nas 3 larguras com 200/403 corretos, console sem erro e sem rolagem lateral; axe-core 4.14.1 em 56 telas com 0 violações; restauração real com 37 de 37 tabelas conferidas.
  - Agendador de cron único (`crm-etapa8/testes/portao/agendador.txt`): horários com o processo em UTC, Asia/Tokyo e America/Los_Angeles, 10 de 10 em cada; `run.php` duas vezes sem repetir backup, limpeza ou resumo. Passou.
  - Correções do portão: `restaurar.php --conferir` passou a recusar `INSERT ...; DROP TABLE ...` e texto puro com extensão `.sql.gz`; contagem de follow-ups atrasados do vendedor corrigida. Conferido depois da correção.
- Ressalvas: `docs/RESSALVAS_PORTAO_ETAPA8.md`.

## Etapa 9: pós-venda, agenda, SRI e troca de vendedor

- Data: 08/12/2026. Merge: PR 9, commit `09350f6`.
- O que foi testado e o resultado:
  - Construção (`crm-etapa9/testes/construcao/`): venda gerando pedido, conflito de agenda, alerta de atraso, assistência, pós-montagem, troca de vendedor, painel de pós-venda conferido à mão, cron duas vezes sem efeito a mais, telas novas nas 3 larguras e regressão de 33 telas. Passou.
  - Revisão (02, `crm-etapa9/revisao02/`): nenhum Crítico; 2 Importantes corrigidos.
  - Teste independente (08, `crm-etapa9/testes/teste08/`): **aprovado com ressalvas**. Perfis e acesso indevido, SRI (inclusive com 1 byte trocado), painel contra o banco (9 números), cron 2x e migration 011 em banco vazio. Os 2 Importantes de acessibilidade encontrados na agenda foram corrigidos no portão (axe 0 violações na agenda e no painel em 1366 e 390).
  - Ajustes pedidos pela usuária (troca só das tarefas do vendedor anterior; venda desfeita cancela os compromissos futuros e cria a tarefa de aviso): teste 08 em `crm-etapa9/testes/teste08_ajustes/`, **aprovado** (9 combinações sem falha, cron 2x sem efeito a mais, axe 0 violações).
- Ressalvas: `docs/RESSALVAS_PORTAO_ETAPA9.md`.

## Correção da venda fechada e "Reabrir venda"

- Data: 08/12/2026. Merge: PR 10, commit `2be5700`.
- O que foi testado: venda fechada só vai para a etapa cancelada (bloqueio no servidor e na tela, para todos os perfis); botão "Reabrir venda" só para o gestor; Purchase da API de Conversões nunca reenviado nem duplicado; tarefas automáticas de lead sem vendedor indo para o gestor.
- Resultado:
  - Construção (`crm-etapa9/testes/correcao_venda/`): servidor 108 de 108, Purchase 26 de 26, telas 76 de 76, tela desatualizada 10 de 10, cron 2x sem efeito a mais, 66 telas de regressão.
  - Revisão 02: nenhum Crítico ou Importante.
  - Teste independente 08 (`correcao_venda/teste_08/`): **aprovado**, 369 de 369 verificações; axe 0 violações.

## Venda cancelada só volta para o funil pelo gestor

- Data: 08/12/2026. Merge: PR 11, commit `e3d97ee`.
- O que foi testado: o vendedor não tira uma venda cancelada de volta para etapa aberta, Perdido ou Não qualificado; o gestor pode; o vendedor continua podendo cancelar e refazer a venda.
- Resultado:
  - Construção (`crm-etapa9/testes/cancelado_gestor/`): servidor 47 de 47, telas 73 de 73, regra 13 de 13, transação 4 de 4.
  - Revisão 02: nada Crítico ou Importante.
  - Teste independente 08 (`cancelado_gestor/teste_08/`): **aprovado**, 229 de 229; axe 0 violações.

## Migrations em MySQL 8 e MariaDB

- Data: 08/12/2026. Merge: PR 12, commit `2e0901e`.
- O que foi testado: as migrations 011, 012 e 013 reescritas sem sintaxe exclusiva do MariaDB (cada ALTER consulta o `information_schema` antes) e a instalação do zero com as 13 migrations.
- Resultado:
  - Instalação do zero pelo `install.php` em banco vazio, com usuário de banco sem privilégio de root (`crm-etapa9/testes/migrations_mysql_mariadb/prova1e2_*.txt`): MySQL 8.0.46, MariaDB 10.6.28 e MariaDB 10.11.14, todas com "Instalação concluída", 13 migrations e 38 tabelas. Rodar de novo não aplica nada.
  - Esquema final (`prova3_comparacao_esquemas.txt`): igual nos três servidores e igual ao das migrations antigas. A única diferença, que já existia, são as 3 colunas JSON da 001 (tipo JSON no MySQL, LONGTEXT com validação no MariaDB).
  - Banco já existente (`prova4_*`): 001 a 010 com dados e depois 011 a 013, no MySQL 8 e no MariaDB 10.6, com os dados preservados. Controle: a 012 antiga dava ERROR 1064 no MySQL 8.
  - Uso do app no MySQL 8 (`prova5_*`): login, telas, venda, compromisso, Reabrir venda e cron 2x sem erro de SQL, também com 5.000 leads de teste.
  - Revisão 02 (`revisao_02.md`): nada Crítico ou Importante.
  - Teste independente 08 (`teste_08/`): 477 de 478. A falha era uma consulta das Conversões que não funcionava no MySQL 8; foi corrigida no mesmo PR e o reteste (`teste_08/reteste/`) deu 155 de 155 no MySQL 8.0.46 e no MariaDB 10.11.14.
  - `php ferramentas/conferir_migrations.php`: OK nas 13 migrations.

## O que ainda não foi testado

- Hostinger: versão real do banco, LiteSpeed, `.htaccess`, cabeçalhos do servidor e o cron do hPanel. A conferência no ar fica para a publicação.
- Envio real para a Meta (WhatsApp, Marketing API e API de Conversões).
- Safari/WebKit e aparelho físico.
- As telas das etapas 8 e 9 e das correções rodaram no MariaDB 10.11. No MySQL 8.0.46 rodaram a instalação, os fluxos e 31 telas do teste das migrations. O MariaDB 10.6 só foi coberto pela instalação do zero, pelo banco já existente e pela comparação de esquema.
