// Pequenas melhorias de uso. O sistema funciona sem JavaScript também,
// isso aqui é só para deixar a experiência mais agradável.

// Na listagem, mudar status/prioridade já aplica o filtro.
var formFiltros = document.getElementById('form-filtros');
if (formFiltros) {
    formFiltros.querySelectorAll('select').forEach(function (select) {
        select.addEventListener('change', function () {
            formFiltros.submit();
        });
    });
}

// Contador de caracteres da descrição ao abrir chamado.
var descricao = document.querySelector('textarea[name="descricao"]');
var contador = document.getElementById('contador-descricao');
if (descricao && contador) {
    var atualizar = function () {
        contador.textContent = descricao.value.length;
    };
    descricao.addEventListener('input', atualizar);
    atualizar();
}

// Dica do que cada prioridade significa na prática.
var prioridade = document.getElementById('prioridade');
var dica = document.getElementById('dica-prioridade');
if (prioridade && dica) {
    var dicas = {
        alta: 'Algo parou de funcionar e está atrapalhando o trabalho de várias pessoas.',
        media: 'Problema chato, mas dá para contornar por enquanto.',
        baixa: 'Pedido sem pressa: instalação, ajuste, dúvida.'
    };
    var mostrar = function () {
        dica.textContent = dicas[prioridade.value] || '';
    };
    prioridade.addEventListener('change', mostrar);
    mostrar();
}
