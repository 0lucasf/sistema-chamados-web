# Sistema de Chamados de Suporte

[![CI](https://github.com/0lucasf/sistema-chamados-web/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/sistema-chamados-web/actions/workflows/ci.yml)

Fiz esse sistema pensando num problema que vejo em escola e empresa pequena:
pedido de suporte feito de boca, no corredor, que depois ninguém lembra quem
pediu, quando pediu e se já foi resolvido.

Aqui o pedido vira um chamado com número, responsável pelo pedido, setor,
prioridade e prazo. Quem atende atualiza o status e deixa comentário, e tudo
fica registrado no histórico.


## Telas

Capturas reais do sistema rodando localmente, com os dados fictícios de exemplo do `database.sql`:

![Lista de chamados ordenada por urgência](docs/screenshots/chamados.png)
![Formulário de abertura de chamado](docs/screenshots/novo.png)

## Como funciona

- **Login com papéis:** solicitante abre e acompanha os próprios
  chamados (comenta e pode cancelar); técnico atende todos, mudando
  status e comentando, mas não cancela nem reabre encerrado; admin faz
  tudo, incluindo cancelar e reabrir. A permissão é conferida no
  servidor, não só escondendo botão.
- **Abrir chamado:** título, descrição, setor, categoria
  (computador, rede, impressora, sistema, outro) e prioridade. Quem
  pediu é a conta logada, nunca um nome digitado.
- **Prazo automático pela prioridade:** alta = 4 horas, média = 24 horas,
  baixa = 72 horas. Chamado aberto com prazo estourado aparece marcado como
  atrasado na lista.
- **Lista de chamados:** ordenada para o mais urgente aparecer primeiro,
  com filtro por status e prioridade e busca por título, pessoa ou setor.
- **Detalhe do chamado:** dados completos, histórico de atualizações e
  formulário para mudar o status (aberto, em andamento, aguardando,
  resolvido, cancelado) com comentário.

Os dados de exemplo do `database.sql` são situações típicas de uma escola:
laboratório sem internet, impressora da secretaria atolando papel, projetor
falhando...

## Tecnologias

- PHP 8 orientado a objetos, sem framework
- MySQL via PDO, só com prepared statements
- HTML5, CSS e um pouco de JavaScript (filtro automático, contador de
  caracteres, dica de prioridade) — o sistema funciona mesmo com o
  JavaScript desligado

## Rodando localmente

Precisa de PHP 8+ e MySQL/MariaDB (XAMPP serve).

```bash
# 1. criar o banco e as tabelas, com os exemplos
mysql -u root -p < database.sql

# 2. configurar a conexão
cp config.example.php config.php
# edite o config.php com seu usuário/senha do MySQL

# 3. subir o servidor
php -S localhost:8001 -t public
```

Depois é só abrir <http://localhost:8001> e entrar com um dos usuários
de exemplo (um de cada papel; troque as senhas em uso real):

- **Admin:** `admin@exemplo.com` / `admin123`
- **Técnico:** `tecnico@exemplo.com` / `tecnico123`
- **Solicitante:** `solicitante@exemplo.com` / `solicitante123`
  (os chamados de exemplo pertencem a ela)

## Estrutura do projeto

```
sistema-chamados-web/
├── app/
│   ├── Database.php          # conexão PDO
│   ├── Auth.php              # login com papéis e sessão
│   ├── ChamadoRepository.php # consultas, permissões, prazo, histórico
│   └── helpers.php           # rótulos, datas, CSRF
├── public/
│   ├── login.php             # entrar
│   ├── sair.php              # sair (POST com CSRF)
│   ├── index.php             # lista com filtros e busca
│   ├── novo.php              # abrir chamado
│   ├── chamado.php           # detalhe + atualizar status
├── tests/
│   └── integracao.php        # papéis, concorrência, rollback (MariaDB real)
│   ├── _topo.php             # cabeçalho/rodapé
│   └── assets/
│       ├── css/estilo.css
│       └── js/app.js
├── config.example.php
└── database.sql
```

## O que aprendi

- Modelar regra de negócio simples no banco e no código: prazo calculado pela
  prioridade, status com ENUM, histórico em tabela separada.
- Ordenar a listagem pelo que importa (status, prioridade, prazo) usando
  `FIELD()` no MySQL em vez de ordenar na mão no PHP.
- Tratar formulário com validação no servidor e manter os valores digitados
  quando dá erro, para a pessoa não perder o que escreveu.
- Escape de saída em tudo que vem do usuário, para não abrir brecha de XSS
  num campo de descrição qualquer.

## O que ainda falta

- Tela de administração de usuários (hoje os usuários entram pelo
  `database.sql`/SQL, com papel definido na tabela `usuarios`).
- Aviso por e-mail quando um chamado novo é aberto ou vence o prazo.
- Anexo de foto/print do problema.

Projeto de estudo e portfólio — ainda não está em uso em nenhum lugar.

## Modelagem do banco

![Diagrama entidade-relacionamento do sistema de chamados: usuários têm papel (solicitante, técnico ou admin); um chamado pertence opcionalmente a um solicitante (chamado antigo, de antes do login, pode não ter dono) e tem zero ou muitos registros de histórico, cada um ligado opcionalmente ao usuário que fez a ação.](docs/diagrams/modelo-de-dados.svg)

[Ampliar diagrama](docs/diagrams/modelo-de-dados.svg)

Leitura do diagrama: a cardinalidade foi conferida no `database.sql` — FK marcada `NULL` é opcional (0..1) e campo sem marca é `NOT NULL`. O quadro inferior separa o que o **banco** garante (FK, `CHECK`, trigger, `ENUM`) do que a **aplicação** garante (regra no PHP). Fonte editável (Mermaid): [docs/diagrams/modelo-de-dados.mmd](docs/diagrams/modelo-de-dados.mmd).

## Regras de negócio e exemplo

- **Prazo automático pela prioridade**: alta = 4 horas, média = 24 horas,
  baixa = 72 horas, gravado em `prazo_em` na abertura. Chamado aberto com
  prazo estourado aparece marcado como atrasado.
- **Ordenação por urgência**: a lista usa `FIELD()` do MySQL para ordenar
  por status e prioridade antes do prazo — o mais urgente primeiro, sem
  ordenar na mão no PHP.
- **Histórico separado**: cada mudança de status (aberto, em andamento,
  aguardando, resolvido, cancelado) grava autor, comentário e horário;
  resolver grava `resolvido_em`. A atualização lê o chamado com a linha
  travada (`FOR UPDATE`) dentro da transação, então duas atualizações
  simultâneas entram em fila e o histórico nunca conta uma história
  diferente do status final.
- Funciona sem JavaScript; o JS só melhora filtro e contador.

## Segurança e erros

- **Login com limite de tentativas:** 10 falhas em 15 minutos para o
  mesmo par conta + IP bloqueiam novas tentativas até a janela passar
  (HTTP 429 com `Retry-After`); acerto limpa o contador e o bloqueio
  não se estende sozinho. O contador fica num arquivo no diretório
  temporário do servidor — em hospedagem com vários servidores, o
  limite vale por servidor.
- **Headers de segurança** em todas as páginas: CSP (`script-src`
  só do próprio site), `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy`, `Permissions-Policy` e HSTS quando a requisição
  já é HTTPS (o cookie de sessão também ganha `Secure` em HTTPS).
- **Credencial de demonstração só em localhost:** a conta de exemplo
  do `database.sql` e a senha de banco padrão (vazia ou `masterkey`)
  são recusadas fora de localhost. Para publicar, troque a senha do
  usuário no banco e a do banco no `config.php`; para uma demonstração
  pública consciente, declare `'permitir_credencial_demo' => true`
  no `config.php`.

- **Login com `password_hash`** e papéis (solicitante/técnico/admin)
  conferidos no servidor em cada leitura e gravação: solicitante não
  vê nem mexe em chamado alheio (responde 404, igual a id inexistente),
  técnico não cancela nem reabre encerrado, e o histórico guarda o
  `usuario_id` de quem fez cada ação. Senhas dos usuários de exemplo
  são públicas de propósito — troque antes de qualquer uso real.
- Token CSRF nos formulários que gravam dados e cookie de sessão
  `httponly`/`samesite=Lax`.
- Consultas com prepared statements do PDO e saída escapada com
  `htmlspecialchars` (sem brecha de XSS pelos campos de texto).
- O `config.php` fica fora do Git pelo `.gitignore`. Para uso real, crie
  um usuário MySQL/MariaDB próprio, só com acesso a este banco, em vez de
  usar o `root` — em instalações Debian/Ubuntu o `root` do MariaDB usa
  autenticação pelo socket do sistema e a conexão do PHP com
  `root`/senha vazia é recusada (`Access denied for user 'root'@'localhost'`).
- Validação é feita no servidor; quando uma regra recusa a operação, a
  tela mostra o motivo e mantém o que foi digitado.

## Backup e atualização de um banco existente

O `database.sql` cria tabelas com `IF NOT EXISTS` e os exemplos só entram
se ainda não existirem, então importar de novo não duplica os dados de
exemplo — mas ele **não é ferramenta de migração**: mudança de estrutura
num banco com dados reais deve ser um script de `ALTER TABLE` separado,
testado antes numa cópia.

Backup e restauração com as ferramentas oficiais:

```bash
# usuário numa variável de ambiente temporária; a senha o próprio
# cliente pede no prompt (-p sem valor), sem eco e sem ir para o histórico
read -r -p 'Usuário do MySQL: ' DB_USER
export DB_USER
mysqldump -u "$DB_USER" -p sistema_chamados > backup-AAAA-MM-DD.sql
mysql -u "$DB_USER" -p sistema_chamados < backup-AAAA-MM-DD.sql   # restaura por cima: confira o banco alvo antes
unset DB_USER
```

Antes de qualquer atualização de estrutura: backup, teste do script numa
cópia restaurada, e só então aplicação no banco em uso.

## Testes

Suíte de integração em `tests/integracao.php` (27 casos), rodada no CI
contra um **MariaDB 10.11 real**: o workflow importa o `database.sql`
duas vezes (reimportar não duplica os exemplos), roda os testes
(funcional, permissões/login de exemplo, precisão monetária,
transação/rollback e concorrência com dois processos disputando o
mesmo registro) e faz backup com `mysqldump` restaurando num banco
novo e comparando as contagens. Também confere a sintaxe PHP
(`php -l`) em PHP 8.2 e 8.3.

Para rodar local, com um banco descartável criado pelo `database.sql`:

```bash
TEST_DSN='mysql:host=127.0.0.1;dbname=sistema_chamados;charset=utf8mb4' \
TEST_USER=root TEST_PASS=... php tests/integracao.php
```

Os testes usam dados fictícios com prefixo `TESTE-` e apagam tudo no
fim. Roteiro manual rápido, com os exemplos recém-importados:

1. Entrar como solicitante e conferir que só aparecem os chamados dela.
2. Abrir um chamado de prioridade alta e conferir o prazo de 4 horas.
3. Entrar como técnico, mudar o status com comentário e ver o histórico
   com autor e papel; tentar cancelar (recusado — cancelar é do admin).
4. Entrar como admin e cancelar/reabrir um chamado.

Há ainda a suíte de segurança de login em `tests/seguranca.php`
(19 casos, sem banco): limite de tentativas por conta + IP,
credencial de demonstração só em localhost e senha de banco
padrão recusada fora de localhost e página genérica de erro interno sem vazar detalhe. Ela roda no CI em PHP 8.2 e
8.3 (`php tests/seguranca.php` para rodar local). Somando as
suítes, o projeto tem 46 casos de teste.

## Licença e autoria

Feito por Lucas França como projeto de estudo/portfólio. Licença MIT —
veja o arquivo [LICENSE](LICENSE).
