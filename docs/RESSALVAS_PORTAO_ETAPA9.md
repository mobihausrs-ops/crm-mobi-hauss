# Ressalvas do Portão de entrega: Etapa 9 (pós-venda e agenda)

Nenhum item Crítico ficou aberto. As ressalvas da Etapa 8 continuam em `docs/RESSALVAS_PORTAO_ETAPA8.md` (o item 13, troca de vendedor, foi resolvido nesta etapa).

## Corrigido antes da entrega
- Importante (02): a tarefa de confirmação sumia quando o compromisso voltava ao horário anterior ou era cancelado e reagendado. Agora reabre a mesma tarefa.
- Importante (02): a auditoria gravava o nome do montador. Agora grava só que foi preenchido.
- Importante (08): contraste abaixo de 4,5:1 na agenda (itens "Não compareceu" e "Cancelado" com opacidade, e dias fora do mês). Corrigido; axe com 0 violações na agenda semana e mês, em 1366 e 390 px.
- Importante (08): no mês, o número do dia não fazia parte do nome lido pelo leitor de tela (WCAG 2.5.3). Corrigido.
- Melhoria (08): resolver a assistência deixava a visita futura agendada e a tarefa de confirmação ativa. Agora a visita futura é cancelada junto, e a tarefa também.
- Melhoria (08): o painel de pós-venda contava pedidos cancelados no tempo de resolução, no NPS e nas avaliações. Corrigido.
- Melhoria (08): "antes era 0 · antes 0" repetido nos cartões. Corrigido.

- Ajustes da usuária (08/12/2026), revisão 02: a edição de etapa em Configurações > Funis podia desfazer vendas em lote sem confirmação (agora bloqueia trocar o tipo de ou para "ganho" com oportunidades na etapa); o cron não terminava uma venda desfeita para etapa aberta (agora termina). Os dois eram Importantes.
- Ajustes da usuária, teste 08: a tarefa "Avisar cliente e montador do cancelamento" nascia atrasada (vencia na hora do cancelamento). Agora vence às 23h59 do dia, no horário da loja (testado: cancelamento às 11h10, vence 23h59 do mesmo dia).

## Conferir na Hostinger durante a migração (bloqueiam até serem conferidos)
1. Rodar as migrations 011, 012 e 013 (a 013 é da correção da venda fechada: duas colunas novas em `historico_etapas`, sem conferência prévia). Antes da 011, conferir que `pedidos` não tem duas linhas da mesma oportunidade (a chave única nova falharia). **Ordem obrigatória (revisão 02 da correção):** a 013 roda ANTES de subir o código novo; com o código novo e sem as colunas `evento`/`detalhe`, toda mudança de etapa falha (o INSERT em `historico_etapas` usa as colunas novas). A 012 e a 013 usam `ADD COLUMN IF NOT EXISTS`, que existe no MariaDB e não no MySQL 8: conferir no hPanel que o banco é MariaDB (a cópia local é MariaDB 10.11); se for MySQL, trocar o comando antes de rodar.
   - Gravidade: Importante. Bloqueia: sim. Quem: 11.
2. SRI: abrir as telas no ar e ver o console sem erro de integridade. Aqui os hashes foram conferidos contra os pacotes oficiais do npm, porque o jsDelivr está bloqueado nesta cópia.
   - Gravidade: Importante. Bloqueia: sim. Quem: 11 publica, 08 confere no ar.

## Decisões que a usuária pode querer rever (não bloqueiam)
3. (Resolvido, decisão da usuária em 08/12/2026) Na troca de vendedor passam para o novo só as tarefas pendentes que estavam atribuídas ao vendedor anterior; as do gestor, de outros usuários e sem responsável continuam com quem estavam. Compromissos futuros do vendedor anterior continuam passando. Histórico, auditoria e linha do tempo com as contagens. Evidência: `crm-etapa9/testes/ajustes/t1_troca.txt`.
4. (Resolvido, decisão da usuária em 08/12/2026) A tarefa de confirmação vai para o vendedor do lead, às 9h do dia anterior (a atendente usa o perfil vendedor). Lead sem vendedor: a tarefa vai para o gestor (vale também para o aviso de cancelamento e a pós-montagem; ver "Correção da venda fechada").
5. (Resolvido, decisão da usuária em 08/12/2026; desde a correção da venda fechada, a venda só sai da etapa ganho para a etapa cancelado, ou pelo "Reabrir venda" do gestor para uma etapa aberta) Venda desfeita cancela o pedido e os compromissos futuros ainda agendados ligados a ele (do pedido, das assistências do pedido e, da mesma oportunidade, entrega, montagem, medição e assistência), com o motivo (`status_motivo`, migration 012), e as confirmações deles; cria a tarefa "Avisar cliente e montador do cancelamento" para o vendedor do lead (uma por cancelamento). Pedido Em produção ou Pronto: aviso com confirmação na tela, e o servidor só desfaz com `confirmado` (sem ele, 409). Venda refeita reativa o pedido; os compromissos cancelados não voltam sozinhos. Evidências: `crm-etapa9/testes/ajustes/`.
6. Conflito de agenda é aviso, não bloqueio ("Agendar mesmo assim"). Quem: usuária.
7. Pedido automático só para vendas fechadas depois da migration 011; vendas antigas têm o botão "Criar pedido". Quem: usuária.

## Melhorias de código anotadas (não bloqueiam)
8. Compromisso cancelado some da agenda (não há filtro "mostrar cancelados"); só dá para reagendar pela ficha do lead. Quem: 07.
9. O aviso de conflito mostra a um vendedor o tipo e o horário dos compromissos de outro vendedor (sem o nome do cliente). Quem: 10.
10. Quem é responsável por um compromisso sem ser dono do lead não vê esse compromisso na agenda. Quem: usuária decide antes de ligar mais vendedores; 10 faz.
11. O servidor aceita trocar o tipo de um compromisso de assistência na edição (a tela trava). Quem: 10.
12. Reabrir a tarefa "Pedir avaliação" não desmarca o pedido. Quem: 10.
13. A limpeza das confirmações não usa índice (hoje é leve) e o índice `idx_pedidos_oport` ficou redundante. Quem: 10.
14. O 409 do aviso de conflito aparece no console como "Failed to load resource" (resposta esperada, igual ao WhatsApp duplicado da Etapa 2). O 409 do aviso de venda desfeita (pedido Em produção ou Pronto) aparece do mesmo jeito. Quem: nenhum.

## Dados de teste (só na cópia local, não vão para a Hostinger)
15. Registros E9, E9R e E9P (compromisso 40 e a tarefa de confirmação dele) no `crm_teste`, além dos E8S da Etapa 8. Apagar só com o ok da usuária. Os dados E9A dos ajustes de 08/12/2026 foram apagados no fim dos testes (ficaram só linhas de auditoria e o histórico de logins). Os dados E9D da correção da venda fechada (22 oportunidades, a etapa extra "E9D Venda fechada 2" e o usuário gestor de teste) também foram apagados no fim (ficaram só linhas de auditoria); o envio das Conversões, pausado durante o teste, voltou ao normal.

## Ajustes da usuária (08/12/2026): pontos para ela saber ou decidir (não bloqueiam)
16. Tarefa atribuída a outro **vendedor** num lead que não é dele continua com ele na troca, mas ele não a enxerga (regra de escopo da Etapa 8: o vendedor vê as tarefas sem lead dele e todas as dos leads que são dele). Gestor vê tudo, então tarefas do gestor não têm o problema. **Decisão da usuária (08/12/2026), anotada como melhoria, não bloqueia e não foi implementada:** "usuário sempre vê as tarefas atribuídas a ele, mesmo em lead de outro vendedor, com dados básicos do lead". Gravidade: Melhoria. Quem: 10 (servidor: `Acesso::escopoTarefas` e o que a tarefa mostra do lead) e 07 (tela), numa próxima etapa; definir antes quais são os "dados básicos" (sugestão para a usuária confirmar: nome e etapa, sem telefone, conversa nem valores).
17. A tarefa "Avisar cliente e montador do cancelamento" é criada em todo cancelamento, mesmo sem compromisso futuro (a descrição diz "Nenhum compromisso futuro estava agendado"), e continua pendente se a venda for refeita antes de alguém avisar. Quem: usuária decide se quer outro comportamento; 10 faz.
18. Visita ao showroom e apresentação de projeto da mesma oportunidade não são canceladas com a venda (só entrega, montagem, medição e assistência, como pedido). Quem: usuária.

## Correção da venda fechada (decisões da usuária, 08/12/2026; branch `correcao-venda-fechada`)
Feito (evidências em `crm-etapa9/testes/correcao_venda/`):
- Venda fechada (etapa do tipo ganho) só vai para a etapa do tipo cancelado. Qualquer outro destino (aberta, perdido, não qualificado e também outra etapa do tipo ganho) é recusado pelo servidor com 409 e a mensagem "Venda fechada só pode ser cancelada. Para corrigir um lançamento, use Reabrir venda.", sem gravar nada, para todos os perfis e por todos os caminhos (Kanban arrastando e "Mover", seletor da ficha, painel da conversa; todos usam `POST /oportunidades/{id}/mover`, o único que muda `etapa_id` ou `data_venda` de oportunidade existente; a ficha ignora esses campos). A tela mostra a mesma mensagem antes de chamar o servidor e devolve o cartão/seletor. Ganho → cancelado continua igual (data, motivo e o aviso de pedido Em produção/Pronto).
- "Reabrir venda" na ficha, só gestor (servidor exige gestor, CSRF e `confirmado: 1`): janela com o status do pedido, quantos compromissos futuros serão cancelados e a escolha da etapa (só etapas abertas ativas do funil). Cancela o pedido e os compromissos futuros (mesma regra da venda desfeita, motivo "Venda reaberta por <gestor>: a oportunidade voltou para a etapa "X"."), cria a tarefa de aviso, limpa data, valor, "presencial" e `fechado_em` (a regra que a venda desfeita já usava) e move, tudo numa transação. Linha do tempo: "Venda reaberta" com o resumo (migration 013). Auditoria `venda_reaberta` (de/para etapa, pedido, status do pedido, contagens, tarefa, quem fez), sem nome nem texto livre.
- Purchase: a linha da venda é única por oportunidade (`crm-{id}-venda`) e enviado/falhou/enviando nunca voltam para a fila. Provado: fechar, reabrir, fechar de novo, cancelar, fechar de novo, reabrir, fechar e cron 2x com a venda enviada, pendente e falha: sempre uma linha só; a enviada e a falha ficam intactas; a pendente nunca foi enviada e segue na fila para um único envio. Não precisou mudar `Conversoes`.
- Tarefas automáticas da Etapa 9 (aviso de cancelamento, confirmação, pós-montagem) em lead sem vendedor vão para o gestor: o gestor que fez a ação; sem gestor na ação (cron, linha de comando), o primeiro gestor ativo por id (`PosVenda::responsavelTarefa`).

Ressalvas novas (não bloqueiam):
19. Ganho → outra etapa do tipo ganho também é bloqueado (decisão do construtor, a confirmar): mudar entre etapas de venda refaz data, valor e `fechado_em`, ou seja, relança a venda; a correção é pelo "Reabrir venda". Hoje há uma etapa ganho por funil e não há troca de funil na tela. Quem: usuária confirma.
20. "Reabrir venda" só volta para etapas abertas (decisão do construtor, a confirmar): cancelado tem caminho próprio (data, motivo e OrderCanceled); perdido e não qualificado pedem motivo e podem ser escolhidos depois de reabrir, pelo caminho normal. Quem: usuária confirma.
21. Venda fechada de novo depois de reaberta reativa o mesmo pedido com o status que ele tinha (regra da Etapa 9 para venda refeita); os compromissos cancelados não voltam sozinhos. Quem: usuária decide se quer o pedido de volta em Contrato.
22. Tela desatualizada (a venda foi fechada por outra pessoa depois que a tela abriu) e destino que pede dados (orçamento, motivo): a janela de dados abre antes e só depois o servidor recusa com a mensagem. Nada é gravado. Gravidade: Melhoria. Quem: 07.
23. Tarefas automáticas da Etapa 3 (follow-ups, recompra) em lead sem vendedor continuam sem responsável (o gestor vê todas). Vendedor inativo continua sendo "o vendedor do lead". A decisão da usuária foi aplicada às tarefas da Etapa 9. Quem: usuária decide se estende; 10 faz.
24. O 409 do bloqueio aparece no console como "Failed to load resource" só quando a tela está desatualizada (normalmente a tela bloqueia antes de chamar o servidor), como no item 14. Quem: nenhum.
25. (Revisão 02) Tarefa automática da Etapa 9 que nasceu com o gestor porque o lead não tinha vendedor continua com o gestor quando depois o lead recebe um vendedor (a troca de vendedor só move as tarefas do vendedor anterior, regra do ajuste de 08/12/2026, e lead sem vendedor não tem "anterior"). Quem: usuária decide se essas tarefas devem passar para o novo vendedor; 10 faz.
26. (Revisão 02) Purchase já enviado de uma venda reaberta fica na Meta (nenhum OrderCanceled é enviado na reabertura, só no cancelamento), e a venda fechada de novo não reenvia o valor corrigido. Está dentro da decisão da usuária (nunca reenviar nem duplicar) e o texto da janela avisa. Quem: 04 avalia o efeito na otimização das campanhas.
27. (Teste 08) O vendedor consegue reabrir uma venda sem o gestor em dois passos: ganho → cancelado (permitido a todos, com data e motivo, pedido e compromissos futuros cancelados) → etapa aberta. O cancelamento fica registrado, mas o resultado é o mesmo do "Reabrir venda", que é só do gestor. Gravidade: Importante (regra de negócio). Quem: usuária decide se cancelado → aberta também passa a ser só do gestor; 10 faz.
28. (Teste 08) A mensagem exata do bloqueio diz "use Reabrir venda" também para o vendedor, que não tem o botão (a ficha dele diz "peça ao gestor para reabrir a venda"). O texto foi definido pela usuária. Gravidade: Melhoria. Quem: usuária decide; 07 aplica.
29. (Teste 08) Em 390 px o aviso vermelho cobre o "Mover para…" do cartão por cerca de 7 segundos (padrão anterior a esta correção). Gravidade: Melhoria. Quem: 07.
