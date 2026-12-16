# Sistema de Chamados de Suporte

Fiz esse sistema pensando num problema que vejo em escola e empresa pequena:
pedido de suporte feito de boca, no corredor, que depois ninguém lembra quem
pediu, quando pediu e se já foi resolvido.

Aqui o pedido vira um chamado com número, responsável pelo pedido, setor,
prioridade e prazo. Quem atende atualiza o status e deixa comentário, e tudo
fica registrado no histórico.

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
