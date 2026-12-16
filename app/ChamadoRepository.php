<?php

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/helpers.php';

class ChamadoRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * Lista chamados com filtros opcionais.
     * Abertos primeiro, ordenados por prioridade e prazo — quem está
     * atrasado e é urgente aparece no topo, que é o que importa.
     */
    public function listar(array $filtros = []): array
    {
        $where = [];
        $params = [];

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

    public function buscar(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM chamados WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $chamado = $stmt->fetch();
        return $chamado === false ? null : $chamado;
    }

    public function criar(array $dados): int
    {
        // O prazo é calculado pelo próprio banco, no mesmo relógio
        // do criado_em — assim não há diferença de fuso entre os dois.
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO chamados
                    (titulo, descricao, solicitante, setor, categoria, prioridade, prazo_em)
                 VALUES
                    (:titulo, :descricao, :solicitante, :setor, :categoria, :prioridade,
                     DATE_ADD(NOW(), INTERVAL :prazo_horas HOUR))'
            );
            $stmt->execute($dados + ['prazo_horas' => prazoHoras($dados['prioridade'])]);
            $id = (int) $this->db->lastInsertId();

            $this->registrarHistorico($id, $dados['solicitante'], 'Chamado aberto.');
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Atualiza o status e grava no histórico. Se o chamado for
     * resolvido, marca a data; se reabrir, limpa a marcação.
     */
    public function atualizarStatus(int $id, string $novoStatus, string $autor, string $comentario = ''): void
    {
        $chamado = $this->buscar($id);
        if (!$chamado) {
            throw new InvalidArgumentException('Chamado não encontrado.');
        }

        // A data de resolução só é marcada na transição para
        // "resolvido": comentar depois não pode mudar essa data.
        if ($novoStatus === 'resolvido' && $chamado['status'] !== 'resolvido') {
            $resolvidoEm = (new DateTime())->format('Y-m-d H:i:s');
        } elseif ($novoStatus === 'resolvido') {
            $resolvidoEm = $chamado['resolvido_em'];
        } else {
            $resolvidoEm = null;
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'UPDATE chamados SET status = :status, resolvido_em = :resolvido_em
                  WHERE id = :id'
            );
            $stmt->execute([
                'status'       => $novoStatus,
                'resolvido_em' => $resolvidoEm,
                'id'           => $id,
            ]);

            if ($chamado['status'] !== $novoStatus) {
                $this->registrarHistorico(
                    $id,
                    $autor,
                    'Status alterado de "' . rotuloStatus($chamado['status']) .
                    '" para "' . rotuloStatus($novoStatus) . '".'
                );
            }
            if (trim($comentario) !== '') {
                $this->registrarHistorico($id, $autor, trim($comentario));
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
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

    private function registrarHistorico(int $chamadoId, string $autor, string $texto): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO chamado_historico (chamado_id, autor, texto)
             VALUES (:chamado_id, :autor, :texto)'
        );
        $stmt->execute([
            'chamado_id' => $chamadoId,
            'autor'      => $autor,
            'texto'      => $texto,
        ]);
    }

    /** Contagem por status para os cartões do topo da listagem. */
    public function contagemPorStatus(): array
    {
        $rows = $this->db->query(
            'SELECT status, COUNT(*) AS total FROM chamados GROUP BY status'
        )->fetchAll();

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
