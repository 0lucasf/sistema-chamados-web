<?php
require_once __DIR__ . '/_topo.php';
iniciarSessao();
require_once __DIR__ . '/../app/ChamadoRepository.php';

$usuario = Auth::exigirLogin();
$repo = new ChamadoRepository();
$id = (int) ($_GET['id'] ?? 0);
// Quem não pode ver recebe o mesmo 404 de id inexistente.
$chamado = $repo->buscarPara($usuario, $id);

if (!$chamado) {
    http_response_code(404);
    topo('Chamado não encontrado');
    echo '<h1>Chamado não encontrado</h1><p><a href="index.php">Voltar para a lista</a></p>';
    rodape();
    exit;
}

$erros = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfValidar();
    $status = texto($_POST['status'] ?? '');
    $comentario = trim(texto($_POST['comentario'] ?? ''));

    if (!in_array($status, ChamadoRepository::STATUS, true)) {
        $erros[] = 'Status inválido.';
    }
    if (mb_strlen($comentario) > 5000) {
        $erros[] = 'O comentário ficou longo demais (máximo 5000 caracteres).';
    }
    if ($status === $chamado['status'] && $comentario === '') {
        $erros[] = 'Mude o status ou escreva um comentário.';
    }

    if (!$erros) {
        try {
            // A permissão do papel é conferida de novo dentro do
            // repositório, com a linha travada — o select da tela é
            // só conveniência, não é a barreira.
            $repo->atualizarStatus($id, $status, $usuario, $comentario);
            aviso('Chamado atualizado.');
            header('Location: chamado.php?id=' . $id);
            exit;
        } catch (InvalidArgumentException $ex) {
            $erros[] = $ex->getMessage();
            $chamado = $repo->buscarPara($usuario, $id) ?? $chamado;
        }
    }
}

$historico = $repo->historico($id);

topo('Chamado #' . $id);
?>
<p><a href="index.php">&larr; Voltar para a lista</a></p>

<h1>#<?= $id ?> — <?= e($chamado['titulo']) ?></h1>

<div class="detalhes">
    <p>
        <span class="selo prioridade-<?= e($chamado['prioridade']) ?>"><?= rotuloPrioridade($chamado['prioridade']) ?></span>
        <span class="selo status-<?= e($chamado['status']) ?>"><?= rotuloStatus($chamado['status']) ?></span>
        <?php if (estaAtrasado($chamado)): ?>
            <span class="selo atrasado-selo">Prazo estourado</span>
        <?php endif; ?>
    </p>
    <table class="tabela-info">
        <tr><th>Solicitante</th><td><?= e($chamado['solicitante']) ?></td></tr>
        <tr><th>Setor</th><td><?= e($chamado['setor']) ?></td></tr>
        <tr><th>Categoria</th><td><?= rotuloCategoria($chamado['categoria']) ?></td></tr>
        <tr><th>Aberto em</th><td><?= dataHora($chamado['criado_em']) ?></td></tr>
        <tr><th>Prazo</th><td><?= dataHora($chamado['prazo_em']) ?></td></tr>
        <?php if ($chamado['resolvido_em']): ?>
            <tr><th>Resolvido em</th><td><?= dataHora($chamado['resolvido_em']) ?></td></tr>
        <?php endif; ?>
    </table>
    <h2>Descrição</h2>
    <p class="descricao"><?= nl2br(e($chamado['descricao'])) ?></p>
</div>

<h2>Histórico</h2>
<ul class="historico">
    <?php foreach ($historico as $item): ?>
    <li>
        <small><?= dataHora($item['criado_em']) ?> · <?= e($item['autor']) ?></small>
        <p><?= nl2br(e($item['texto'])) ?></p>
    </li>
    <?php endforeach; ?>
</ul>

<h2>Atualizar chamado</h2>
<?php foreach ($erros as $erro): ?>
    <p class="erro"><?= e($erro) ?></p>
<?php endforeach; ?>

<form class="formulario" method="post">
    <?= csrfInput() ?>
    <label>
        Novo status
        <select name="status">
            <option value="<?= e($chamado['status']) ?>" selected>
                <?= rotuloStatus($chamado['status']) ?> (manter, só comentar)
            </option>
            <?php foreach (ChamadoRepository::statusPermitidos($usuario, $chamado) as $s): ?>
                <option value="<?= $s ?>"><?= rotuloStatus($s) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Comentário
        <textarea name="comentario" rows="3"
                  placeholder="Ex.: troquei o cabo e voltou a funcionar"></textarea>
    </label>
    <p>Atualizando como <strong><?= e($usuario['nome']) ?></strong>
       (<?= e(rotuloPapel($usuario['papel'])) ?>).</p>
    <button class="botao botao-principal" type="submit">Salvar atualização</button>
</form>
<?php rodape(); ?>
