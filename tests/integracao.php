<?php
/**
 * Testes funcionais, de permissão e de concorrência contra um
 * MariaDB/MySQL real e descartável, com database.sql importado.
 *
 * Uso:
 *   TEST_DSN='mysql:host=127.0.0.1;dbname=sistema_chamados;charset=utf8mb4' \
 *   TEST_USER=root TEST_PASS=root php tests/integracao.php
 *
 * Cria usuários e chamados fictícios com prefixo TESTE- e apaga tudo
 * no fim. Sai com código 1 se qualquer caso falhar.
 */
require __DIR__ . '/../app/Auth.php';
require __DIR__ . '/../app/ChamadoRepository.php';

function conectarTeste(): PDO
{
    $dsn = getenv('TEST_DSN') ?: '';
    if ($dsn === '') {
        fwrite(STDERR, "Defina TEST_DSN (banco descartável com database.sql importado).\n");
        exit(2);
    }
    return new PDO($dsn, getenv('TEST_USER') ?: 'root', getenv('TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

// Modo trabalhador: o teste de concorrência sobe dois processos deste
// mesmo arquivo disputando o mesmo chamado ao mesmo tempo.
if (($argv[1] ?? '') === 'worker') {
    // worker <chamado_id> <novo_status> <email>
    $db = conectarTeste();
    $stmt = $db->prepare('SELECT id, nome, email, papel FROM usuarios WHERE email = ?');
    $stmt->execute([$argv[4]]);
    $usuario = $stmt->fetch();
    $usuario['id'] = (int) $usuario['id'];
    try {
        (new ChamadoRepository($db))->atualizarStatus(
            (int) $argv[2], $argv[3], $usuario, 'Atualização simultânea de teste.'
        );
        echo "OK\n";
    } catch (Throwable $e) {
        echo 'ERRO: ' . $e->getMessage() . "\n";
    }
    exit(0);
}

$falhas = 0;
$total = 0;
function caso(string $nome, bool $ok): void
{
    global $falhas, $total;
    $total++;
    if (!$ok) {
        $falhas++;
    }
    echo ($ok ? 'ok   ' : 'FALHA') . " - $nome\n";
}

$db = conectarTeste();
$repo = new ChamadoRepository($db);

// Usuários fictícios de teste, um por papel (+ um desativado).
$criarUsuario = function (string $nome, string $email, string $senha, string $papel, int $ativo = 1) use ($db): array {
    $db->prepare('DELETE FROM usuarios WHERE email = ?')->execute([$email]);
    $db->prepare(
        'INSERT INTO usuarios (nome, email, senha_hash, papel, ativo) VALUES (?, ?, ?, ?, ?)'
    )->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $papel, $ativo]);
    return ['id' => (int) $db->lastInsertId(), 'nome' => $nome, 'email' => $email, 'papel' => $papel];
};

$sol  = $criarUsuario('TESTE Solicitante', 'teste-sol@exemplo.com', 'sol12345', 'solicitante');
$sol2 = $criarUsuario('TESTE Outra Solicitante', 'teste-sol2@exemplo.com', 'sol12345', 'solicitante');
$tec  = $criarUsuario('TESTE Técnico', 'teste-tec@exemplo.com', 'tec12345', 'tecnico');
$adm  = $criarUsuario('TESTE Admin', 'teste-adm@exemplo.com', 'adm12345', 'admin');
$criarUsuario('TESTE Desativado', 'teste-off@exemplo.com', 'off12345', 'tecnico', 0);

$idsCriados = [];
try {
    // --- Autenticação -------------------------------------------------
    caso('login com senha certa entra e traz o papel',
        (Auth::tentarLogin($db, 'teste-tec@exemplo.com', 'tec12345')['papel'] ?? '') === 'tecnico');
    caso('login com senha errada é recusado',
        Auth::tentarLogin($db, 'teste-tec@exemplo.com', 'errada') === null);
    caso('login com e-mail inexistente é recusado',
        Auth::tentarLogin($db, 'ninguem@exemplo.com', 'tec12345') === null);
    caso('usuário desativado não entra nem com a senha certa',
        Auth::tentarLogin($db, 'teste-off@exemplo.com', 'off12345') === null);
    caso('usuários de exemplo do database.sql entram (admin/tecnico/solicitante)',
        Auth::tentarLogin($db, 'admin@exemplo.com', 'admin123') !== null
        && Auth::tentarLogin($db, 'tecnico@exemplo.com', 'tecnico123') !== null
        && Auth::tentarLogin($db, 'solicitante@exemplo.com', 'solicitante123') !== null);

    // --- Abertura e visibilidade por papel ----------------------------
    $novo = fn (array $u, string $titulo, string $prioridade = 'alta'): int =>
        $repo->criar([
            'titulo' => $titulo, 'descricao' => 'Descrição de teste com detalhe.',
            'setor' => 'TESTE', 'categoria' => 'outro', 'prioridade' => $prioridade,
        ], $u);

    $idSol = $novo($sol, 'TESTE chamado da solicitante');
    $idsCriados[] = $idSol;
    $idSol2 = $novo($sol2, 'TESTE chamado de outra pessoa');
    $idsCriados[] = $idSol2;

    $chamado = $repo->buscarPara($sol, $idSol);
    caso('solicitante abre e o chamado fica ligado à conta dela',
        $chamado !== null && (int) $chamado['solicitante_id'] === $sol['id']
        && $chamado['solicitante'] === 'TESTE Solicitante');
    caso('prazo de prioridade alta é ~4h a partir da abertura',
        abs(strtotime($chamado['prazo_em']) - strtotime($chamado['criado_em']) - 4 * 3600) <= 5);
    caso('solicitante não vê chamado de outra pessoa (null, igual a inexistente)',
        $repo->buscarPara($sol, $idSol2) === null
        && $repo->buscarPara($sol, 999999999) === null);
    caso('técnico e admin veem chamado de qualquer solicitante',
        $repo->buscarPara($tec, $idSol2) !== null
        && $repo->buscarPara($adm, $idSol2) !== null);

    $listaSol = array_column($repo->listar(['busca' => 'TESTE chamado'], $sol), 'id');
    caso('lista da solicitante só traz os próprios chamados',
        in_array($idSol, array_map('intval', $listaSol), true)
        && !in_array($idSol2, array_map('intval', $listaSol), true));
    caso('contagem da solicitante não inclui chamado alheio',
        $repo->contagemPorStatus($sol)['aberto']
        === (int) $db->query("SELECT COUNT(*) FROM chamados WHERE solicitante_id = {$sol['id']} AND status = 'aberto'")->fetchColumn());

    // --- Autorização nas atualizações ---------------------------------
    $recusou = function (callable $fn): bool {
        try {
            $fn();
            return false;
        } catch (InvalidArgumentException) {
            return true;
        }
    };

    caso('solicitante não muda status do próprio chamado (só comenta/cancela)',
        $recusou(fn () => $repo->atualizarStatus($idSol, 'em_andamento', $sol)));
    caso('solicitante não mexe em chamado alheio nem comentando',
        $recusou(fn () => $repo->atualizarStatus($idSol2, 'aberto', $sol, 'oi')));
    $repo->atualizarStatus($idSol, 'aberto', $sol, 'TESTE comentário da solicitante.');
    caso('solicitante comenta no próprio chamado mantendo o status',
        $repo->buscarPara($sol, $idSol)['status'] === 'aberto');

    $repo->atualizarStatus($idSol, 'em_andamento', $tec, 'TESTE assumindo.');
    caso('técnico muda status de chamado alheio',
        $repo->buscarPara($tec, $idSol)['status'] === 'em_andamento');
    caso('técnico não cancela chamado',
        $recusou(fn () => $repo->atualizarStatus($idSol, 'cancelado', $tec)));

    $repo->atualizarStatus($idSol, 'resolvido', $tec);
    $resolvido = $repo->buscarPara($tec, $idSol);
    caso('resolver marca resolvido_em no relógio do banco',
        $resolvido['status'] === 'resolvido' && $resolvido['resolvido_em'] !== null);
    $repo->atualizarStatus($idSol, 'resolvido', $tec, 'TESTE comentário pós-resolução.');
    caso('comentar depois de resolvido não muda resolvido_em',
        $repo->buscarPara($tec, $idSol)['resolvido_em'] === $resolvido['resolvido_em']);
    caso('transição resolvido -> aguardando é recusada (só reabre p/ aberto)',
        $recusou(fn () => $repo->atualizarStatus($idSol, 'aguardando', $adm)));
    caso('técnico não reabre chamado resolvido',
        $recusou(fn () => $repo->atualizarStatus($idSol, 'aberto', $tec)));
    $repo->atualizarStatus($idSol, 'aberto', $adm);
    caso('admin reabre e resolvido_em é limpo',
        $repo->buscarPara($adm, $idSol)['resolvido_em'] === null);

    $repo->atualizarStatus($idSol2, 'cancelado', $sol2);
    caso('solicitante cancela o próprio chamado aberto',
        $repo->buscarPara($adm, $idSol2)['status'] === 'cancelado');

    // --- Histórico e rastreabilidade ----------------------------------
    $historico = $repo->historico($idSol);
    $textos = array_column($historico, 'texto');
    caso('histórico registra abertura, mudanças e comentários em ordem',
        $textos[0] === 'Chamado aberto.'
        && in_array('Status alterado de "Aberto" para "Em andamento".', $textos, true)
        && in_array('Status alterado de "Resolvido" para "Aberto".', $textos, true));
    caso('histórico guarda autor e usuario_id de quem fez cada ação',
        array_reduce($historico, fn ($c, $h) => $c && $h['usuario_id'] !== null && $h['autor'] !== '', true));

    // --- Rollback: atualização recusada não grava nada ----------------
    $antes = count($repo->historico($idSol));
    $statusAntes = $repo->buscarPara($adm, $idSol)['status'];
    $recusou(fn () => $repo->atualizarStatus($idSol, 'cancelado', $tec));
    caso('atualização recusada não muda status nem grava histórico',
        $repo->buscarPara($adm, $idSol)['status'] === $statusAntes
        && count($repo->historico($idSol)) === $antes);

    // --- Concorrência: dois processos disputando o mesmo chamado ------
    // Admin cancela x técnico resolve, ao mesmo tempo, num chamado
    // aberto: só um pode vencer; o outro lê o status já gravado
    // (linha travada) e é recusado. O histórico tem que contar uma
    // história só, coerente com o status final.
    $idDisputa = $novo($sol, 'TESTE disputa simultânea');
    $idsCriados[] = $idDisputa;

    $disparar = function (array $args): array {
        $processos = [];
        foreach ($args as $a) {
            $processos[] = proc_open(
                array_merge([PHP_BINARY, __FILE__, 'worker'], $a),
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            $processos[count($processos) - 1] = [$processos[count($processos) - 1], $pipes];
        }
        $saidas = [];
        foreach ($processos as [$proc, $pipes]) {
            $saidas[] = trim(stream_get_contents($pipes[1]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
        }
        return $saidas;
    };

    $saidas = $disparar([
        [(string) $idDisputa, 'cancelado', 'teste-adm@exemplo.com'],
        [(string) $idDisputa, 'resolvido', 'teste-tec@exemplo.com'],
    ]);
    $vitorias = count(array_filter($saidas, fn ($s) => $s === 'OK'));
    $final = $repo->buscarPara($adm, $idDisputa);
    $mudancas = array_values(array_filter(
        array_column($repo->historico($idDisputa), 'texto'),
        fn ($t) => str_starts_with($t, 'Status alterado')
    ));
    caso('duas atualizações simultâneas incompatíveis: exatamente uma vence',
        $vitorias === 1);
    caso('histórico da disputa tem uma mudança só, batendo com o status final',
        count($mudancas) === 1
        && str_contains($mudancas[0], 'para "' . rotuloStatus($final['status']) . '"'));
} finally {
    foreach ($idsCriados as $id) {
        $db->prepare('DELETE FROM chamados WHERE id = ?')->execute([$id]);
    }
    $db->exec("DELETE FROM usuarios WHERE email LIKE 'teste-%@exemplo.com'");
}

echo "\n$total casos, $falhas falha(s)\n";
exit($falhas === 0 ? 0 : 1);
