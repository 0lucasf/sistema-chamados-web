<?php
require_once __DIR__ . '/_topo.php';
iniciarSessao();
require_once __DIR__ . '/../app/ChamadoRepository.php';

$usuario = Auth::exigirLogin();
$repo = new ChamadoRepository();

$filtros = [
    'status'     => texto($_GET['status'] ?? ''),
    'prioridade' => texto($_GET['prioridade'] ?? ''),
    'busca'      => trim(texto($_GET['busca'] ?? '')),
];
// Filtro fora da lista conhecida é ignorado, não vira erro.
if (!in_array($filtros['status'], ['aberto', 'em_andamento', 'aguardando', 'resolvido', 'cancelado'], true)) {
    $filtros['status'] = '';
}
if (!in_array($filtros['prioridade'], ['baixa', 'media', 'alta'], true)) {
    $filtros['prioridade'] = '';
}
$chamados = $repo->listar($filtros, $usuario);
$contagem = $repo->contagemPorStatus($usuario);

topo('Chamados');
?>
<h1>Chamados</h1>

<div class="resumo">
    <span><strong><?= $contagem['aberto'] ?></strong> abertos</span>
    <span><strong><?= $contagem['em_andamento'] ?></strong> em andamento</span>
    <span><strong><?= $contagem['aguardando'] ?></strong> aguardando</span>
    <span><strong><?= $contagem['resolvido'] ?></strong> resolvidos</span>
</div>

<form class="filtros" method="get" id="form-filtros">
    <input type="search" name="busca" placeholder="Buscar por título, pessoa ou setor..."
           value="<?= e($filtros['busca']) ?>">
    <select name="status">
        <option value="">Todos os status</option>
        <?php foreach (['aberto', 'em_andamento', 'aguardando', 'resolvido', 'cancelado'] as $s): ?>
            <option value="<?= $s ?>" <?= $filtros['status'] === $s ? 'selected' : '' ?>>
                <?= rotuloStatus($s) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <select name="prioridade">
        <option value="">Todas as prioridades</option>
        <?php foreach (['alta', 'media', 'baixa'] as $p): ?>
            <option value="<?= $p ?>" <?= $filtros['prioridade'] === $p ? 'selected' : '' ?>>
                <?= rotuloPrioridade($p) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button class="botao" type="submit">Filtrar</button>
</form>

<?php if (!$chamados): ?>
    <p class="vazio">Nenhum chamado encontrado com esses filtros.</p>
<?php else: ?>
<div class="lista">
    <?php foreach ($chamados as $c): ?>
    <a class="chamado" href="chamado.php?id=<?= (int) $c['id'] ?>">
        <div class="chamado-info">
            <strong>#<?= (int) $c['id'] ?> — <?= e($c['titulo']) ?></strong>
            <small>
                <?= e($c['solicitante']) ?> · <?= e($c['setor']) ?> ·
                <?= rotuloCategoria($c['categoria']) ?> · aberto em <?= dataHora($c['criado_em']) ?>
            </small>
        </div>
        <div class="chamado-meta">
            <span class="selo prioridade-<?= e($c['prioridade']) ?>"><?= rotuloPrioridade($c['prioridade']) ?></span>
            <span class="selo status-<?= e($c['status']) ?>"><?= rotuloStatus($c['status']) ?></span>
            <small class="<?= estaAtrasado($c) ? 'atrasado' : '' ?>">
                Prazo: <?= dataHora($c['prazo_em']) ?><?= estaAtrasado($c) ? ' (atrasado)' : '' ?>
            </small>
        </div>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php rodape(); ?>
