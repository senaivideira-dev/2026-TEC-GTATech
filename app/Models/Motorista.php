<?php

namespace App\Models;

class Motorista
{
    // Lista todos os motoristas cadastrados, incluindo o e-mail do usuário vinculado.
    public static function listar(): array
    {
        return db()->query(
            'SELECT m.*, u.email AS login_email
             FROM motoristas m
             LEFT JOIN usuarios u ON u.id = m.usuario_id
             ORDER BY m.nome ASC'
        )->fetchAll();
    }

    // Busca um motorista pelo ID. Retorna null se não encontrado.
    public static function buscar(int $id): ?array
    {
        $st = db()->prepare('SELECT * FROM motoristas WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    // Verifica se um usuário já está vinculado a um motorista, ignorando um ID específico (útil para edição).
    public static function usuarioJaVinculado(int $usuarioId, int $ignorarId = 0): bool
    {
        $st = db()->prepare(
            'SELECT id FROM motoristas
             WHERE usuario_id = ? AND id <> ?'
        );
        $st->execute([$usuarioId, $ignorarId]);
        return (bool)$st->fetch();
    }

    // Cria um novo motorista.
    public static function criar(array $d): void
    {
        // Insere um novo registro na tabela de motoristas com os dados fornecidos.
        db()->prepare(
            'INSERT INTO motoristas
            (usuario_id, nome, cpf, cnh, telefone, placa_veiculo, modelo_veiculo)
            VALUES (?,?,?,?,?,?,?)'
        )->execute([
            $d['usuario_id'],
            $d['nome'],
            $d['cpf'],
            $d['cnh'],
            $d['telefone'],
            $d['placa_veiculo'],
            $d['modelo_veiculo']
        ]);
    }

    // Atualiza os dados de um motorista existente.
    public static function atualizar(int $id, array $d): void
    {
        // Atualiza o registro do motorista com os novos dados fornecidos.
        db()->prepare(
            'UPDATE motoristas
             SET usuario_id = ?, nome = ?, cpf = ?, cnh = ?,
                 telefone = ?, placa_veiculo = ?, modelo_veiculo = ?
             WHERE id = ?'
        )->execute([
            $d['usuario_id'],
            $d['nome'],
            $d['cpf'],
            $d['cnh'],
            $d['telefone'],
            $d['placa_veiculo'],
            $d['modelo_veiculo'],
            $id
        ]);
    }

    // Exclui um motorista pelo ID.
    public static function excluir(int $id): void
    {  
        db()->prepare('DELETE FROM motoristas WHERE id = ?')->execute([$id]);
    }

    // Lista pronta para o <select> da nota: rótulo + valores já nos nomes dos campos da nota
    public static function paraSelecao(): array
    {
        $itens = [];

        // Para cada motorista, cria um array com o ID, rótulo principal e os valores mapeados para os campos da nota.
        foreach (self::listar() as $m) {
            $itens[] = [
                'id' => $m['id'],
                'rotulo' => $m['nome'] . (
                    $m['placa_veiculo']
                    ? ' — ' . $m['placa_veiculo']
                    : ''
                ),
                // Mapeia os campos do motorista para os campos correspondentes na nota.
                'valores' => [
                    'motorista' => (string)$m['nome'],
                    'placa' => (string)($m['placa_veiculo'] ?? '')
                ],
            ];
        }

        return $itens;
    }
}