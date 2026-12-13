# Ressalvas do Portão de entrega: Etapa 8 (v1.0.0-rc1)

Tudo o que ficou aberto depois do portão. Cada item traz a gravidade (régua do time: Crítico, Importante, Melhoria), se bloqueia a publicação e quem corrige. Nenhum item Crítico ficou aberto.

"Bloqueia a publicação" quer dizer que não dá para liberar o CRM para a equipe sem resolver ou conferir o item. As conferências na Hostinger são feitas na migração ("Migração do GitHub para a Hostinger").

## A. Conferir na Hostinger durante a migração (bloqueiam até serem conferidos)

1. Caso da pasta do subdomínio (guia, parte 1): Caso A (`domains/crm.mobihauss.com.br/public_html`) ou Caso B (dentro do `public_html` do site principal). No Caso B, ajustar `caminho_app.php` e o caminho do cron.
   - Gravidade: Importante. Bloqueia: sim. Quem: 11 na Fase 1.
2. `.htaccess` lido pelo LiteSpeed (só foi testado no Apache): `app/`, `storage`, backups e arquivos sensíveis precisam responder 403/404 no ar.
   - Gravidade: Importante. Bloqueia: sim. Quem: 11 publica, 08 confere no ar.
3. PHP 8.3 também na linha de comando do cron (`/usr/bin/php`), extensões zip e zlib, `display_errors` desligado, `max_allowed_packet` do MySQL (webhook de até 3 MB numa linha do backup), tempo máximo do cron.
   - Gravidade: Importante. Bloqueia: sim. Quem: 11 na Fase 1.
4. Teste do fuso real do cron (`date`, `date -u`, fuso do PHP) e registro no `ESTADO_DO_PROJETO.md`. O CRM não depende do resultado (o agendador usa America/Sao_Paulo), mas fica registrado.
   - Gravidade: Melhoria (registro). Bloqueia: não. Quem: 11 na Fase 1.
5. MySQL 8 ou MariaDB 10.2 ou mais novo (funções de janela `LEAD()` dos painéis, Etapa 7).
   - Gravidade: Importante. Bloqueia: sim. Quem: 11 na Fase 1.
6. (Na Etapa 9 os 5 arquivos de CDN foram conferidos contra os pacotes oficiais do npm; falta só a conferência no ar.) SRI do Chart.js 4.6.3 conferido byte a byte contra o jsDelivr (o proxy da cópia local bloqueou o download, Etapa 7).
   - Gravidade: Importante (gráficos não carregam se estiver errado). Bloqueia: sim. Quem: 11, conferência 08.
7. `install.php` apagado depois de instalar; pasta `ferramentas/` não enviada.
   - Gravidade: Importante. Bloqueia: sim. Quem: 11.
8. Webhook do WhatsApp: em que tela da Meta fica o app secret, se a WABA precisa estar inscrita no app (`subscribed_apps`) e se os campos `smb_*` e `history` aparecem para este app (guia, parte 9, "conferir no painel").
   - Gravidade: Importante (sem isso o WhatsApp não chega ao CRM). Bloqueia: sim, a liberação do WhatsApp. Quem: usuária no painel da Meta, com o guia; 11 confere.

## B. Dependem da usuária (bloqueiam só a parte indicada)

9. Segredos no `app/config.php`, digitados pela usuária: senha SMTP (sem ela, "Esqueci minha senha" e o resumo por e-mail não saem), tokens do WhatsApp e da Meta, dataset e token da API de Conversões.
   - Gravidade: Importante. Bloqueia: a liberação para a equipe (SMTP) e cada integração sem o seu token. Quem: usuária.
10. Espaço em disco: o pacote de mídia é completo todo dia e fica 14 dias (até 14 vezes a pasta de mídia). Conferir a cota do plano; se faltar, decidir menos dias para os arquivos ou mais espaço.
    - Gravidade: Importante. Bloqueia: não (a aba Saúde mostra o espaço). Quem: 11 confere a cota, usuária decide.
11. Os backups do CRM ficam no mesmo servidor e provavelmente fora do backup automático da Hostinger. Manter o backup da Hostinger ligado e baixar uma cópia de vez em quando.
    - Gravidade: Importante. Bloqueia: não. Quem: usuária (rotina), 11 orienta.
12. Margens por linha, meta de ROAS, metas do mês e preço por mensagem (Etapa 7). Sem eles, os painéis mostram "—" nesses campos.
    - Gravidade: Melhoria. Bloqueia: não. Quem: usuária em Configurações.
13. (Resolvido na Etapa 9: troca pela ficha, tarefas pendentes passam para o novo vendedor.) Troca de vendedor de um lead: não existia tela. Decidir se as tarefas pendentes passam para o novo vendedor (hoje ficam só para o gestor).
    - Gravidade: Melhoria (decisão de regra). Bloqueia: não. Quem: usuária decide, 07 e 10 fazem.
14. Limpeza dos dados de teste da cópia local (E7Q, E8S, auditoria dos logins de teste). Só existem no banco local.
    - Gravidade: Melhoria. Bloqueia: não (não vão para a Hostinger). Quem: usuária autoriza.

## C. Melhorias de código anotadas (não bloqueiam a publicação)

15. Validade dos tokens não é consultada (a aba Saúde mostra "não verificada"); exige chamada nova à Meta com fonte oficial. Quem: 10.
16. (Resolvido em 13/12/2026: grava `conversoes_ultima_execucao` a cada execução; Saúde do sistema mostra.) A API de Conversões não grava o horário da última execução do cron, só o do último envio aceito. Quem: 10.
17. (Resolvido em 13/12/2026: sai com 2.) `backup.php` à mão sai com código 0 quando outro backup está rodando. Quem: 10.
18. (Resolvido em 13/12/2026: confere CRC32 e tamanho do rodapé do gzip.) `restaurar.php --conferir` não recusa dados extras depois do fim do gzip (a restauração real só executa comandos válidos). Quem: 10.
19. Views, triggers e rotinas do banco não entram no backup (hoje não existe nenhuma; se surgir view, o backup avisa no log). Quem: 10.
20. (Resolvido em 13/12/2026: CSP libera só a pasta de cada pacote na versão usada.) CSP libera o host inteiro do jsDelivr (os arquivos têm SRI). Quem: 02/10.
21. (Resolvido em 13/12/2026.) O log não mascara telefone escrito com espaço ou hífen (varredura dos logs locais: 0 ocorrências). Quem: 10.
22. (Resolvido em 13/12/2026: no máximo 1 linha por minuto.) Cada GET errado no webhook grava uma linha de log, sem limite. Quem: 10.
23. (Resolvido em 13/12/2026.) A contagem de oportunidades na lista de Contatos do vendedor inclui as de outros vendedores (só o número, sem dados). Quem: 07.
24. (Resolvido em 13/12/2026: o ID só volta para quem pode abrir o registro.) O erro 409 de duplicidade devolve o ID de um registro de outro vendedor (ele não consegue abrir). Quem: 09 decide, 10 faz.
25. (Resolvido em 13/12/2026: mesma mensagem nos três casos, que já avisa do bloqueio.) A mensagem "Acesso bloqueado" revela que o e-mail existe. Quem: 10.
26. Um login certo zera o limite de tentativas por IP (decisão da Etapa 2). Quem: 09 decide.
27. (Resolvido em 13/12/2026.) O instalador mostra o texto da exceção quando falha (o arquivo é apagado depois de instalar). Quem: 10.
28. (Resolvido em 13/12/2026.) O texto de painel vazio do vendedor cita a palavra "investimento", sem número. Quem: 07.

## D. Fora desta entrega

29. Etapa 9 (pós-venda e agenda): não está na `main`. Vem antes da tag final e da migração.
30. Item 4 da Etapa 8 (roteiro de aceite em produção): fica para o prompt de migração.
