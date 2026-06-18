# Zap Qualify

Zap Qualify é um painel PHP para captação, qualificação e acompanhamento de leads via WhatsApp, integrado à Twilio. O sistema permite enviar mensagens, receber respostas pelo chatbot, qualificar leads por fluxos personalizados e acompanhar histórico, leads, configurações e backups em um painel administrativo.

## Recursos Principais

- Envio de mensagens WhatsApp usando modelos da Twilio.
- Chatbot com menu inicial personalizável.
- Perguntas de qualificação diferentes para cada opção do menu.
- Mensagem final do chatbot personalizável por fluxo.
- Resumo final dinâmico com base nas perguntas respondidas pelo lead.
- Proteção contra duplicidade quando a Twilio reenviar a mesma mensagem.
- Cadastro e gerenciamento de leads.
- Histórico de envios.
- Notificações por e-mail e WhatsApp para novos leads.
- Gestão de usuários e permissões.
- Backups de configuração e backups completos do sistema.
- Painel com navegação lateral por áreas.

## Estrutura

```text
.
├── conf/                         # Configurações-base e fluxos do chatbot
├── css/                          # Estilos do painel
├── database/                     # Schema SQL
├── functions/                    # Funções auxiliares, autenticação e banco
├── js/                           # Scripts do painel
├── partials/                     # Cabeçalho e rodapé do painel
├── check_new_leads.php           # Verificação de novos leads
├── index.php                     # Login
├── lead_redirect.php             # Redirecionamento para atendimento no WhatsApp
├── run_scheduled_messages.php    # Rotina de mensagens agendadas
├── twilio_whatsapp_reply.php     # Webhook de respostas recebidas da Twilio
└── twilio_whatsapp_sender.php    # Painel principal
```

## Requisitos

- PHP 8.1 ou superior recomendado.
- Extensões PHP comuns: `curl`, `json`, `mbstring`, `pdo_mysql`.
- MySQL ou MariaDB, caso o armazenamento em banco esteja habilitado.
- Conta Twilio com WhatsApp configurado.
- Servidor web com HTTPS para o webhook da Twilio.

## Instalação Básica

1. Clone o repositório:

```bash
git clone https://github.com/rmacari/zap-qualify.git
cd zap-qualify
```

2. Crie o arquivo de banco a partir do exemplo:

```bash
cp conf/database.example.php conf/database.php
```

3. Edite `conf/database.php` com os dados do banco.

4. Importe o schema:

```bash
mysql -u usuario -p nome_do_banco < database/schema.sql
```

5. Configure o arquivo principal local:

```text
conf/twilio_whatsapp_sender.conf
```

Esse arquivo deve conter as credenciais e preferências do ambiente, como Twilio, SMTP, modelos e notificações.

6. Garanta permissão de escrita para as pastas usadas em tempo de execução, como:

```text
conf/
logs/
backup/
system_backups/
lead_links/
uploads/
```

## Webhook da Twilio

Configure o webhook de mensagens recebidas do WhatsApp na Twilio para apontar para:

```text
https://seu-dominio.com/zapqualify/twilio_whatsapp_reply.php
```

Método recomendado:

```text
POST
```

No painel da Twilio, procure por **When a message comes in** ou **Incoming Message Webhook** no número/remetente WhatsApp ou no Sandbox, conforme o ambiente utilizado.

## Configuração do Chatbot

No painel administrativo, acesse:

```text
Configurações > Chatbot
```

Cada opção do menu pode ter:

- nome exibido ao lead;
- palavras aceitas;
- posição no menu;
- ação: fazer perguntas, enviar link, enviar mensagem ou falar com atendente;
- mensagem antes das perguntas;
- perguntas de qualificação próprias;
- mensagem final específica;
- opção de exibir link de atendente no final.

A mensagem final específica aceita placeholders, por exemplo:

```text
Obrigado pelas informações.

{resumo}

Nossa equipe vai analisar seus dados e retornar em breve.
```

Placeholders disponíveis:

```text
{resumo}
{tipo}
{tipo_solicitacao}
{nome}
{email}
{destino}
{viajantes}
{origem}
{investimento}
{respostas_adicionais}
```

## Segurança

Este repositório ignora arquivos sensíveis e dados de produção, incluindo:

- `conf/database.php`
- `conf/deploy_ftp.local.php`
- `conf/twilio_whatsapp_sender.conf`
- `conf/users.json`
- `twilio_sessions.json`
- `twilio_leads.csv`
- `twilio_whatsapp_history.csv`
- `logs/`
- `backup/`
- `system_backups/`
- `lead_links/`
- `uploads/`

Não inclua credenciais, tokens, senhas, dados de leads ou arquivos de sessão no Git.

Em uma instalação nova, caso `conf/users.json` não exista, o sistema cria um usuário inicial `admin` com senha temporária gerada automaticamente em:

```text
conf/initial_admin_password.txt
```

Esse arquivo também é ignorado pelo Git. Altere a senha no primeiro acesso.

## Desenvolvimento Local

Para testar localmente com o servidor embutido do PHP:

```bash
php -S 127.0.0.1:8000
```

Depois acesse:

```text
http://127.0.0.1:8000
```

## Deploy

O projeto pode ser publicado em hospedagens PHP tradicionais. Antes de subir alterações para produção, valide pelo menos:

```bash
php -l twilio_whatsapp_sender.php
php -l twilio_whatsapp_reply.php
php -l functions/db.php
php -l functions/twilio_sender_functions.php
php -l functions/twilio_auth_functions.php
```

## Observações

- O arquivo `twilio_whatsapp_reply.php` é o endpoint crítico do chatbot.
- O arquivo `twilio_whatsapp_sender.php` concentra o painel administrativo.
- As configurações do chatbot ficam em `conf/chatbot_flows.json`.
- As perguntas-base e modelos ficam em `conf/chatbot_questions.json` e `conf/chatbot_question_templates.json`.

## Licença

Projeto privado/proprietário, salvo definição diferente pelo mantenedor.
