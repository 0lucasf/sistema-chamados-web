<?php
require_once __DIR__ . '/_topo.php';
iniciarSessao();
require_once __DIR__ . '/../app/ChamadoRepository.php';

$erros = [];
$valores = [
    'titulo'      => '',
    'descricao'   => '',
    'solicitante' => '',
    'setor'       => '',
    'categoria'   => 'outro',
    'prioridade'  => 'media',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfValidar();
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = trim(texto($_POST[$campo] ?? ''));
    }

    if ($valores['titulo'] === '') {
        $erros[] = 'Dê um título curto para o problema.';
    } elseif (mb_strlen($valores['titulo']) > 150) {
        $erros[] = 'O título pode ter no máximo 150 caracteres.';
    }
    if (mb_strlen($valores['descricao']) > 5000) {
        $erros[] = 'A descrição ficou longa demais (máximo 5000 caracteres).';
    }
    if (mb_strlen($valores['solicitante']) > 100) {
        $erros[] = 'O nome pode ter no máximo 100 caracteres.';
    }
    if (mb_strlen($valores['setor']) > 80) {
        $erros[] = 'O setor pode ter no máximo 80 caracteres.';
    }
    if (mb_strlen($valores['descricao']) < 10) {
        $erros[] = 'Descreva o problema com um pouco mais de detalhe (mínimo 10 caracteres).';
    }
    if ($valores['solicitante'] === '') {
        $erros[] = 'Informe seu nome.';
    }
    if ($valores['setor'] === '') {
        $erros[] = 'Informe o setor ou local (ex.: Secretaria, Sala 7).';
    }
    if (!in_array($valores['categoria'], ['computador', 'rede', 'impressora', 'sistema', 'outro'], true)) {
        $erros[] = 'Categoria inválida.';
    }
    if (!in_array($valores['prioridade'], ['baixa', 'media', 'alta'], true)) {
        $erros[] = 'Prioridade inválida.';
    }

    if (!$erros) {
        $id = (new ChamadoRepository())->criar($valores);
        aviso('Chamado #' . $id . ' aberto. Prazo de atendimento: '
            . prazoHoras($valores['prioridade']) . 'h.');
        header('Location: chamado.php?id=' . $id);
        exit;
    }
}

topo('Abrir chamado');
?>
<h1>Abrir chamado</h1>

<?php foreach ($erros as $erro): ?>
    <p class="erro"><?= e($erro) ?></p>
<?php endforeach; ?>

<form class="formulario" method="post">
    <?= csrfInput() ?>

    <label>
        Título *
        <input type="text" name="titulo" maxlength="150" required
               placeholder="Ex.: Computador da secretaria não liga"
               value="<?= e($valores['titulo']) ?>">
    </label>

    <label>
        Descrição do problema *
        <textarea name="descricao" rows="5" required
                  placeholder="O que aconteceu? Desde quando? Já tentou alguma coisa?"><?= e($valores['descricao']) ?></textarea>
        <small class="contador"><span id="contador-descricao">0</span> caracteres</small>
    </label>

    <div class="duas-colunas">
        <label>
            Seu nome *
            <input type="text" name="solicitante" maxlength="100" required
                   value="<?= e($valores['solicitante']) ?>">
        </label>
        <label>
            Setor / local *
            <input type="text" name="setor" maxlength="80" required
                   placeholder="Ex.: Secretaria, Laboratório, Sala 7"
                   value="<?= e($valores['setor']) ?>">
        </label>
    </div>

    <div class="duas-colunas">
        <label>
            Categoria
            <select name="categoria">
                <?php foreach (['computador', 'rede', 'impressora', 'sistema', 'outro'] as $cat): ?>
                    <option value="<?= $cat ?>" <?= $valores['categoria'] === $cat ? 'selected' : '' ?>>
                        <?= rotuloCategoria($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Prioridade
            <select name="prioridade" id="prioridade">
                <?php foreach (['baixa', 'media', 'alta'] as $p): ?>
                    <option value="<?= $p ?>" <?= $valores['prioridade'] === $p ? 'selected' : '' ?>>
                        <?= rotuloPrioridade($p) ?> — prazo de <?= prazoHoras($p) ?>h
                    </option>
                <?php endforeach; ?>
            </select>
            <small id="dica-prioridade"></small>
        </label>
    </div>

    <button class="botao botao-principal" type="submit">Abrir chamado</button>
    <a class="botao" href="index.php">Cancelar</a>
</form>
<?php rodape(); ?>
