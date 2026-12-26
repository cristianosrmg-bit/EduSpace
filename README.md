# EduSpace

## Autores

- Nome: `[Nome do aluno 1]` — Número: `[Número 1]` — GitHub: `[@utilizador1](https://github.com/utilizador1)`
- Nome: `[Nome do aluno 2]` — Número: `[Número 2]` — GitHub: `[@utilizador2](https://github.com/utilizador2)`

## Ideia do protótipo

O EduSpace é um protótipo para reservar salas e equipamentos da instituição. Os utilizadores podem consultar recursos disponíveis e solicitar reservas. As solicitações ficam sujeitas a aprovação por um responsável, permitindo aprovar ou recusar pedidos antes da confirmação da reserva.

## Endereço público

- URL do protótipo: `[https://...]`

## Aspetos técnicos

- PHP puro (sem frameworks) e fuso horário centralizado em `Europe/Lisbon`
- PDO para acesso à base de dados MySQL/MariaDB (`InnoDB`, *prepared statements* reais e bloqueios `FOR UPDATE`)
- Biblioteca externa **PHPMailer v6.9.3** incluída diretamente em `includes/PHPMailer/` (sem dependência de Composer no servidor)
- Fallback local em `logs/emails.log` sempre que `SMTP_HOST`, `SMTP_USER` ou `SMTP_PASS` não estiverem todos preenchidos no `config.php`
- Segurança: proteção CSRF (`bin2hex(random_bytes(32))` + `hash_equals`), `password_hash()` / `password_verify()`, tokens únicos com hash SHA-256, rate limiting em `tentativas_login` e escape HTML com `htmlspecialchars()`

## Mapa de páginas e perfis

| Página | Acesso | Descrição |
| :--- | :--- | :--- |
| `index.php` | Público | Catálogo de salas e equipamentos ativos |
| `recurso.php` | Público | Ficha detalhada do recurso e ocupação semanal |
| `login.php` / `logout.php` | Público / Autenticado | Autenticação com rate limiting e encerramento seguro de sessão |
| `registo.php` / `confirmar_email.php` | Público | Registo de utilizador e ativação de conta por token (24h) |
| `recuperar_password.php` / `redefinir_password.php` | Público | Recuperação de palavra-passe com token de uso único (30 min) |
| `reservar.php` | Autenticado | Submissão de pedido de reserva com controlo transacional (`FOR UPDATE`) |
| `minhas_reservas.php` | Autenticado | Consulta e cancelamento de reservas próprias |
| `responsavel/reservas.php` | `responsavel`, `administrador` | Aprovação e recusa de pedidos com notificação por email |
| `admin/recursos.php` | `administrador` | Gestão de salas/equipamentos, ativação/desativação e responsáveis |

## Instalação local

1. Criar a base de dados (ex.: `brecri_local`) e importar o ficheiro `sql/database.sql` em MySQL/MariaDB.
2. Criar o ficheiro `config.php` a partir do exemplo:

   ```bash
   cp config.example.php config.php
   ```

3. Editar `config.php` com as credenciais locais da base de dados e as configurações SMTP (deixando `SMTP_USER`/`SMTP_PASS` vazios em local para registar os emails em `logs/emails.log`).
4. Colocar o projeto no servidor web local (XAMPP/Laragon) com suporte a PHP e abrir `index.php`.
