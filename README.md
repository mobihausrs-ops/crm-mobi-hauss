# CRM Mobi Hauss

CRM próprio da Mobi Hauss em PHP 8.1+ (testado em 8.3) e MySQL/MariaDB, sem framework e sem build, para a Hostinger compartilhada.

- Estado atual, tabelas, rotas e pendências: [ESTADO_DO_PROJETO.md](ESTADO_DO_PROJETO.md)
- `public_html/`: o que é público (roteador, instalador, assets)
- `app/`: fora da pasta pública (config, classes, views, migrations, cron, storage)

## Instalar
1. Envie `app/` para o lado de `public_html/` (fora da pasta pública) e o conteúdo de `public_html/` para a pasta do subdomínio.
2. Crie um banco MySQL vazio no hPanel.
3. Abra `https://SEU-DOMINIO/install.php`, informe a chave de `app/storage/instalacao.chave`, os dados do banco, a URL e o gestor.
4. Apague `install.php` depois de instalar.
5. Preencha o SMTP em `app/config.php` para a recuperação de senha.

## Atualizar o banco
Novas migrations vão em `app/migrations/NNN_nome.sql` (nunca altere uma já entregue). Aplique com `php app/cron/migrate.php`.
