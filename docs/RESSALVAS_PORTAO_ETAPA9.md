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
1. Rodar as migrations 011 e 012. Antes da 011, conferir que `pedidos` não tem duas linhas da mesma oportunidade (a chave única nova falharia).
   - Gravidade: Importante. Bloqueia: sim. Quem: 11.
2. SRI: abrir as telas no ar e ver o console sem erro de integridade. Aqui os hashes foram conferidos contra os pacotes oficiais do npm, porque o jsDelivr está bloqueado nesta cópia.
   - Gravidade: Importante. Bloqueia: sim. Quem: 11 publica, 08 confere no ar.

## Decisões que a usuária pode querer rever (não bloqueiam)
3. (Resolvido, decisão da usuária em 08/12/2026) Na troca de vendedor passam para o novo só as tarefas pendentes que estavam atribuídas ao vendedor anterior; as do gestor, de outros usuários e sem responsável continuam com quem estavam. Compromissos futuros do vendedor anterior continuam passando. Histórico, auditoria e linha do tempo com as contagens. Evidência: `crm-etapa9/testes/ajustes/t1_troca.txt`.
4. A tarefa de confirmação vai para o vendedor do lead, às 9h do dia anterior (não existe perfil "atendente"). Quem: usuária.
5. (Resolvido, decisão da usuária em 08/12/2026) Venda desfeita (a oportunidade sai da etapa ganho para aberta, perdido, não qualificado ou cancelado) cancela o pedido e os compromissos futuros ainda agendados ligados a ele (do pedido, das assistências do pedido e, da mesma oportunidade, entrega, montagem, medição e assistência), com o motivo (`status_motivo`, migration 012), e as confirmações deles; cria a tarefa "Avisar cliente e montador do cancelamento" para o vendedor do lead (uma por cancelamento). Pedido Em produção ou Pronto: aviso com confirmação na tela, e o servidor só desfaz com `confirmado` (sem ele, 409). Venda refeita reativa o pedido; os compromissos cancelados não voltam sozinhos. Evidências: `crm-etapa9/testes/ajustes/`.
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
15. Registros E9, E9R e E9P (compromisso 40 e a tarefa de confirmação dele) no `crm_teste`, além dos E8S da Etapa 8. Apagar só com o ok da usuária. Os dados E9A dos ajustes de 08/12/2026 foram apagados no fim dos testes (ficaram só linhas de auditoria e o histórico de logins).

## Ajustes da usuária (08/12/2026): pontos para ela saber ou decidir (não bloqueiam)
16. Tarefa atribuída a outro **vendedor** num lead que não é dele continua com ele na troca, mas ele não a enxerga (regra de escopo da Etapa 8: o vendedor vê as tarefas sem lead dele e todas as dos leads que são dele). Gestor vê tudo, então tarefas do gestor não têm o problema. Gravidade: Importante (a tarefa fica sem ninguém que a veja além do gestor). Quem: usuária decide se o vendedor deve ver as tarefas atribuídas a ele em leads de outros; 10 faz.
17. A tarefa "Avisar cliente e montador do cancelamento" é criada em todo cancelamento, mesmo sem compromisso futuro (a descrição diz "Nenhum compromisso futuro estava agendado"), e continua pendente se a venda for refeita antes de alguém avisar. Quem: usuária decide se quer outro comportamento; 10 faz.
18. Visita ao showroom e apresentação de projeto da mesma oportunidade não são canceladas com a venda (só entrega, montagem, medição e assistência, como pedido). Quem: usuária.
