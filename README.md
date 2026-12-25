# EduSpace

## Autores

- Nome: `[Nome do aluno 1]` — Número: `[Número 1]` — GitHub: `[@utilizador1](https://github.com/utilizador1)`
- Nome: `[Nome do aluno 2]` — Número: `[Número 2]` — GitHub: `[@utilizador2](https://github.com/utilizador2)`

## Ideia do protótipo

O EduSpace é um protótipo para reservar salas e equipamentos da instituição. Os utilizadores podem consultar recursos disponíveis e solicitar reservas. As solicitações ficam sujeitas a aprovação por um responsável, permitindo aprovar ou recusar pedidos antes da confirmação da reserva.

## Endereço público

- URL do protótipo: `[https://...]`

## Aspetos técnicos

- PHP puro
- PDO para acesso à base de dados
- MySQL/MariaDB
- PHPMailer para envio de emails por SMTP
- Fallback seguro para a função `mail()` do PHP ou para `logs/emails.log` em ambiente local sem SMTP configurado

## Instalação local

1. Importar o ficheiro `sql/database.sql` para uma base de dados MySQL/MariaDB.
2. Criar o ficheiro `config.php` a partir do exemplo:

   ```bash
   cp config.example.php config.php
   ```

3. Editar `config.php` com as credenciais locais da base de dados e as configurações SMTP.
4. Colocar o projeto num servidor web local com suporte a PHP e abrir `index.php`.
