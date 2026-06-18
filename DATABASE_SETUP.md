# Configuração MariaDB/MySQL

## 1. Criar as tabelas

No painel do hosting, abra o phpMyAdmin ou o gerenciador de banco e execute o SQL de:

```text
database/schema.sql
```

## 2. Configurar credenciais

Copie:

```text
conf/database.example.php
```

para:

```text
conf/database.php
```

Depois preencha os dados do banco MariaDB/MySQL do hosting:

```php
<?php

return [
    'host' => '127.0.0.1',
    'port' => '3306',
    'database' => 'nome_do_banco',
    'username' => 'usuario_do_banco',
    'password' => 'senha_do_banco',
    'charset' => 'utf8mb4',
    'enabled' => '1',
];
```

Use `127.0.0.1` em vez de `localhost` quando aparecer erro de socket como `SQLSTATE[HY000] [2002] No such file or directory`.

Também é possível configurar por variáveis de ambiente:

```text
ZQ_DB_HOST
ZQ_DB_PORT
ZQ_DB_DATABASE
ZQ_DB_USERNAME
ZQ_DB_PASSWORD
ZQ_DB_CHARSET
ZQ_DB_ENABLED
```

## 3. Importar leads antigos

Depois que o banco estiver configurado, rode no terminal do hosting:

```bash
php migrate_csv_to_mysql.php
```

Se preferir fazer pelo navegador, acesse:

```text
migrate_database.php
```

Entre com seu usuário do painel e clique em **Migrar tudo**.

O script importa:

- `twilio_leads.csv` para `zq_leads` e `zq_lead_answers`
- `twilio_whatsapp_history.csv` para `zq_message_history`

## 4. Como o projeto passa a funcionar

- Novos leads são salvos no MariaDB/MySQL.
- O histórico de envios é salvo no MariaDB/MySQL.
- O CSV antigo continua sendo atualizado como fallback/compatibilidade.
- O alerta de novos leads usa o banco quando ele está configurado.
- O painel lista leads e histórico do banco quando ele está configurado.
- Os botões de download continuam baixando CSV, gerado a partir do banco.
