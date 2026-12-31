<?php

require_once __DIR__ . '/seguranca.php';

function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

function dataHora(?string $valor): string
{
    if (!$valor) {
        return '-';
    }
    $d = DateTime::createFromFormat('Y-m-d H:i:s', $valor);
    return $d ? $d->format('d/m/Y H:i') : $valor;
}

// Rótulos em português para os valores guardados no banco.
function rotuloStatus(string $status): string
{
    return [
        'aberto'       => 'Aberto',
        'em_andamento' => 'Em andamento',
        'aguardando'   => 'Aguardando',
        'resolvido'    => 'Resolvido',
        'cancelado'    => 'Cancelado',
    ][$status] ?? $status;
}

function rotuloPrioridade(string $prioridade): string
{
    return [
        'baixa' => 'Baixa',
        'media' => 'Média',
        'alta'  => 'Alta',
    ][$prioridade] ?? $prioridade;
}

function rotuloCategoria(string $categoria): string
{
    return [
        'computador' => 'Computador',
        'rede'       => 'Rede/Internet',
        'impressora' => 'Impressora',
        'sistema'    => 'Sistema/Programa',
        'outro'      => 'Outro',
    ][$categoria] ?? $categoria;
}

// Prazo de atendimento conforme a prioridade, em horas.
function prazoHoras(string $prioridade): int
{
    return ['alta' => 4, 'media' => 24, 'baixa' => 72][$prioridade] ?? 24;
}

// Chamado aberto e com prazo estourado precisa de atenção.
function estaAtrasado(array $chamado): bool
{
    if (in_array($chamado['status'], ['resolvido', 'cancelado'], true)) {
        return false;
    }
    return strtotime($chamado['prazo_em']) < time();
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfInput(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}

function csrfValidar(): void
{
    if (!hash_equals(csrfToken(), texto($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Sessão expirada. Volte e tente de novo.');
    }
}

function aviso(string $mensagem): void
{
    $_SESSION['aviso'] = $mensagem;
}

function pegarAviso(): ?string
{
    $mensagem = $_SESSION['aviso'] ?? null;
    unset($_SESSION['aviso']);
    return $mensagem;
}

function iniciarSessao(): void
{
    enviarHeadersSeguranca();
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure'   => requisicaoHttps(),
        ]);
    }
}

// Campo de formulário como texto; array ou outro tipo vira ''.
function texto(mixed $valor): string
{
    return is_string($valor) ? $valor : '';
}

// Escapa % e _ para a busca tratar os curingas como texto comum.
function escaparLike(string $termo): string
{
    return addcslashes($termo, '%_\\');
}

function rotuloPapel(string $papel): string
{
    return [
        'solicitante' => 'Solicitante',
        'tecnico'     => 'Técnico',
        'admin'       => 'Administrador',
    ][$papel] ?? $papel;
}
