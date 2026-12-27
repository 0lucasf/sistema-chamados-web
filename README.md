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

- **Abrir chamado:** título, descrição, nome, setor, categoria
  (computador, rede, impressora, sistema, outro) e prioridade.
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

Depois é só abrir <http://localhost:8001>. Não tem login — a ideia é ser uma
ferramenta interna simples; o nome de quem atualiza é pedido em cada
atualização e fica no histórico.

## Estrutura do projeto

```
sistema-chamados-web/
├── app/
│   ├── Database.php          # conexão PDO
│   ├── ChamadoRepository.php # consultas e regras (prazo, histórico)
│   └── helpers.php           # rótulos, datas, CSRF
├── public/
│   ├── index.php             # lista com filtros e busca
│   ├── novo.php              # abrir chamado
│   ├── chamado.php           # detalhe + atualizar status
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

- Login de verdade, separando quem abre chamado de quem atende.
- Aviso por e-mail quando um chamado novo é aberto ou vence o prazo.
- Anexo de foto/print do problema.

Projeto de estudo e portfólio — ainda não está em uso em nenhum lugar.

## Modelagem do banco

![Diagrama entidade-relacionamento do sistema de chamados: cada registro de histórico pertence a exatamente um chamado e um chamado pode ter zero ou muitos registros; não há tabela de usuários, solicitante e autor são texto livre.](docs/diagrams/modelo-de-dados.svg)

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
  resolver grava `resolvido_em`.
- Funciona sem JavaScript; o JS só melhora filtro e contador.

## Segurança e erros

- **Não tem login** (decisão assumida para ferramenta interna simples):
  quem acessa a página abre e atualiza chamado, e o nome de quem atualizou
  é digitado a cada atualização. Não exponha na internet sem colocar uma
  autenticação na frente.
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

Não há suíte automatizada ainda. O CI confere a sintaxe PHP (`php -l`) e
importa o `database.sql` num MariaDB limpo. Roteiro manual reproduzível
(sem login, como explicado em Segurança):

1. Abrir a lista: os chamados de exemplo da escola aparecem ordenados por
   urgência, com o atrasado marcado.
2. Abrir um chamado novo de prioridade alta e conferir o prazo de 4 horas.
3. Atualizar o status com comentário e nome, e ver a entrada no histórico.
4. Filtrar por status/prioridade e buscar por setor.

## Licença e autoria

Feito por Lucas França como projeto de estudo/portfólio. Licença MIT —
veja o arquivo [LICENSE](LICENSE).
