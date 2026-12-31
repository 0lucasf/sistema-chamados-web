<?php

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/helpers.php';

/**
 * Chamados, histórico e as regras de quem pode fazer o quê:
 *
 * - solicitante: abre chamado, vê/comenta os próprios e cancela o
 *   próprio enquanto ele não foi encerrado;
 * - tecnico: vê e atende todos (muda status e comenta), mas não
 *   cancela nem reabre chamado resolvido/cancelado;
 * - admin: tudo, incluindo cancelar e reabrir.
 *
 * A conferência é feita aqui dentro, não só escondendo botão na tela:
 * mesmo uma requisição montada na mão esbarra nestas regras.
 */
class ChamadoRepository
{
    public const STATUS = ['aberto', 'em_andamento', 'aguardando', 'resolvido', 'cancelado'];

    // Para onde cada status pode ir. Encerrado só volta para "aberto"
    // (reabertura, só admin) — resolvido não vira "aguardando" direto.
    private const TRANSICOES = [
        'aberto'       => ['em_andamento', 'aguardando', 'resolvido', 'cancelado'],
        'em_andamento' => ['aberto', 'aguardando', 'resolvido', 'cancelado'],
        'aguardando'   => ['aberto', 'em_andamento', 'resolvido', 'cancelado'],
        'resolvido'    => ['aberto'],
        'cancelado'    => ['aberto'],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** Solicitante só enxerga o próprio chamado; tecnico/admin, todos. */
    public static function podeVer(array $usuario, array $chamado): bool
    {
        if (in_array($usuario['papel'], ['tecnico', 'admin'], true)) {
            return true;
        }
        return $chamado['solicitante_id'] !== null
            && (int) $chamado['solicitante_id'] === (int) $usuario['id'];
    }

    /**
     * Status que este usuário pode escolher para este chamado agora
     * (sem contar manter o atual só para comentar). A tela usa para
     * montar o select e atualizarStatus() confere de novo na gravação.
     */
    public static function statusPermitidos(array $usuario, array $chamado): array
    {
        $atual = $chamado['status'];
        if (!self::podeVer($usuario, $chamado)) {
            return [];
        }
        if ($usuario['papel'] === 'solicitante') {
            return in_array($atual, ['resolvido', 'cancelado'], true)
                ? []
                : ['cancelado'];
        }
        $destinos = self::TRANSICOES[$atual] ?? [];
        if ($usuario['papel'] === 'tecnico') {
            // Técnico atende, mas cancelar e reabrir encerrado é do admin.
            if (in_array($atual, ['resolvido', 'cancelado'], true)) {
                return [];
            }
            $destinos = array_values(array_diff($destinos, ['cancelado']));
        }
        return $destinos;
    }

    /**
     * Lista chamados com filtros opcionais, já recortada pelo papel.
     * Abertos primeiro, ordenados por prioridade e prazo — quem está
     * atrasado e é urgente aparece no topo, que é o que importa.
     */
    public function listar(array $filtros, array $usuario): array
    {
        $where = [];
        $params = [];

        if ($usuario['papel'] === 'solicitante') {
            $where[] = 'solicitante_id = :solicitante_id';
            $params['solicitante_id'] = (int) $usuario['id'];
        }
        if (!empty($filtros['status'])) {
            $where[] = 'status = :status';
            $params['status'] = $filtros['status'];
        }
        if (!empty($filtros['prioridade'])) {
            $where[] = 'prioridade = :prioridade';
            $params['prioridade'] = $filtros['prioridade'];
        }
        if (!empty($filtros['busca'])) {
            // Um parâmetro para cada coluna: o PDO com prepares nativos
            // não aceita o mesmo nome repetido na mesma consulta.
            $where[] = '(titulo LIKE :busca_titulo OR descricao LIKE :busca_descricao
                         OR solicitante LIKE :busca_solicitante OR setor LIKE :busca_setor)';
            $termo = '%' . escaparLike($filtros['busca']) . '%';
            $params['busca_titulo'] = $termo;
            $params['busca_descricao'] = $termo;
            $params['busca_solicitante'] = $termo;
            $params['busca_setor'] = $termo;
        }

        $sql = 'SELECT * FROM chamados';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY
                    FIELD(status, 'aberto', 'em_andamento', 'aguardando', 'resolvido', 'cancelado'),
                    FIELD(prioridade, 'alta', 'media', 'baixa'),
                    prazo_em ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Chamado pelo id, se o usuário puder vê-lo. Quem não pode ver
     * recebe null igual a quem pediu um id que não existe — a tela
     * responde 404 nos dois casos, sem confirmar que o chamado existe.
     */
    public function buscarPara(array $usuario, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM chamados WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $chamado = $stmt->fetch();
        if ($chamado === false || !self::podeVer($usuario, $chamado)) {
            return null;
        }
        return $chamado;
    }

    public function criar(array $dados, array $usuario): int
    {
        // O prazo é calculado pelo próprio banco, no mesmo relógio
        // do criado_em — assim não há diferença de fuso entre os dois.
        // Solicitante é quem está logado, nunca um nome digitado.
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO chamados
                    (titulo, descricao, solicitante, solicitante_id, setor,
                     categoria, prioridade, prazo_em)
                 VALUES
                    (:titulo, :descricao, :solicitante, :solicitante_id, :setor,
                     :categoria, :prioridade,
                     DATE_ADD(NOW(), INTERVAL :prazo_horas HOUR))'
            );
            $stmt->execute([
                'titulo'         => $dados['titulo'],
                'descricao'      => $dados['descricao'],
                'solicitante'    => $usuario['nome'],
                'solicitante_id' => (int) $usuario['id'],
                'setor'          => $dados['setor'],
                'categoria'      => $dados['categoria'],
                'prioridade'     => $dados['prioridade'],
                'prazo_horas'    => prazoHoras($dados['prioridade']),
            ]);
            $id = (int) $this->db->lastInsertId();

            $this->registrarHistorico($id, $usuario, 'Chamado aberto.');
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Atualiza o status e/ou comenta, gravando no histórico quem fez.
     *
     * A leitura do chamado acontece dentro da transação, com a linha
     * travada (FOR UPDATE): duas atualizações ao mesmo tempo entram
     * em fila, e a segunda lê o status que a primeira gravou. Sem
     * isso, as duas liam o mesmo status antigo e o histórico dizia
     * "de Aberto para X" duas vezes, sem bater com o status final.
     *
     * @throws InvalidArgumentException papel sem permissão, transição
     *         inválida ou chamado que o usuário não pode ver.
     */
    public function atualizarStatus(int $id, string $novoStatus, array $usuario, string $comentario = ''): void
    {
        if (!in_array($novoStatus, self::STATUS, true)) {
            throw new InvalidArgumentException('Status inválido.');
        }
        $comentario = trim($comentario);

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'SELECT * FROM chamados WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(['id' => $id]);
            $chamado = $stmt->fetch();

            if ($chamado === false || !self::podeVer($usuario, $chamado)) {
                throw new InvalidArgumentException('Chamado não encontrado.');
            }

            $atual = $chamado['status'];
            if ($novoStatus !== $atual
                && !in_array($novoStatus, self::statusPermitidos($usuario, $chamado), true)) {
                throw new InvalidArgumentException(
                    'Seu papel (' . rotuloPapel($usuario['papel']) . ') não pode mudar '
                    . 'um chamado "' . rotuloStatus($atual) . '" para "'
                    . rotuloStatus($novoStatus) . '".'
                );
            }
            if ($novoStatus === $atual && $comentario === '') {
                throw new InvalidArgumentException('Mude o status ou escreva um comentário.');
            }

            // resolvido_em no relógio do banco, igual ao criado_em:
            // marca na transição para resolvido, mantém se já estava
            // resolvido (comentar depois não muda a data) e limpa ao
            // sair de resolvido (reabertura).
            $stmt = $this->db->prepare(
                "UPDATE chamados
                    SET status = ?,
                        resolvido_em = CASE
                            WHEN ? = 'resolvido' AND ? <> 'resolvido' THEN NOW()
                            WHEN ? = 'resolvido' THEN resolvido_em
                            ELSE NULL
                        END
                  WHERE id = ?"
            );
            $stmt->execute([$novoStatus, $novoStatus, $atual, $novoStatus, $id]);

            if ($atual !== $novoStatus) {
                $this->registrarHistorico(
                    $id,
                    $usuario,
                    'Status alterado de "' . rotuloStatus($atual) .
                    '" para "' . rotuloStatus($novoStatus) . '".'
                );
            }
            if ($comentario !== '') {
                $this->registrarHistorico($id, $usuario, $comentario);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function historico(int $chamadoId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM chamado_historico
              WHERE chamado_id = :id
              ORDER BY criado_em ASC, id ASC'
        );
        $stmt->execute(['id' => $chamadoId]);
        return $stmt->fetchAll();
    }

    private function registrarHistorico(int $chamadoId, array $usuario, string $texto): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO chamado_historico (chamado_id, autor, usuario_id, texto)
             VALUES (:chamado_id, :autor, :usuario_id, :texto)'
        );
        $stmt->execute([
            'chamado_id' => $chamadoId,
            'autor'      => $usuario['nome'],
            'usuario_id' => (int) $usuario['id'],
            'texto'      => $texto,
        ]);
    }

    /** Contagem por status para os cartões do topo, recortada pelo papel. */
    public function contagemPorStatus(array $usuario): array
    {
        if ($usuario['papel'] === 'solicitante') {
            $stmt = $this->db->prepare(
                'SELECT status, COUNT(*) AS total FROM chamados
                  WHERE solicitante_id = :id GROUP BY status'
            );
            $stmt->execute(['id' => (int) $usuario['id']]);
            $rows = $stmt->fetchAll();
        } else {
            $rows = $this->db->query(
                'SELECT status, COUNT(*) AS total FROM chamados GROUP BY status'
            )->fetchAll();
        }

        $contagem = [
            'aberto' => 0, 'em_andamento' => 0, 'aguardando' => 0,
            'resolvido' => 0, 'cancelado' => 0,
        ];
        foreach ($rows as $row) {
            $contagem[$row['status']] = (int) $row['total'];
        }
        return $contagem;
    }
}
