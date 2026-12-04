<?php
namespace App\Models;

class Usuario
{
    // Define os perfis de usuário disponíveis no sistema, associando cada perfil a uma descrição legível.
    public const PERFIS = [
        'admin'        => 'Administrador',
        'produtor'     => 'Produtor',
        'motorista'    => 'Motorista',
        'destinatario' => 'Recebedor',
        'trabalhador'  => 'Trabalhador (antigo)',
    ];

    // Busca um usuário pelo e-mail. Retorna null se não encontrado.
    public static function buscarPorEmail(string $email): ?array
    {
        $st = db()->prepare('SELECT * FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        return $st->fetch() ?: null;
    }

    // Busca um usuário pelo ID. Retorna null se não encontrado.
    public static function buscarPorId(int $id): ?array
    {
        $st = db()->prepare('SELECT * FROM usuarios WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    // Verifica se um e-mail já está em uso por outro usuário, ignorando um ID específico (útil para edição).
    public static function emailEmUso(string $email, int $ignorarId = 0): bool
    {
        $st = db()->prepare('SELECT id FROM usuarios WHERE email = ? AND id <> ?');
        $st->execute([$email, $ignorarId]);
        return (bool)$st->fetch();
    }

    // Verifica se um CPF ou CNPJ já está em uso por outro usuário, ignorando um ID específico (útil para edição).
    public static function total(): int
    {
        return (int)db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    }

    // Verifica se um CPF ou CNPJ já está em uso por outro usuário, ignorando um ID específico (útil para edição).
    public static function totalAdmins(): int
    {
        return (int)db()->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")->fetchColumn();
    }

    // Lista todos os usuários cadastrados, incluindo o e-mail do usuário vinculado.
    public static function listarTodos(): array
    {
        return db()->query(
            "SELECT u.*,
                COALESCE(
                    (SELECT produtor FROM produtores WHERE usuario_id = u.id LIMIT 1),
                    (SELECT estabelecimento FROM destinatarios WHERE usuario_id = u.id LIMIT 1),
                    (SELECT nome FROM motoristas WHERE usuario_id = u.id LIMIT 1)
                ) AS vinculo
             FROM usuarios u
             ORDER BY FIELD(u.perfil,'admin','produtor','motorista','destinatario','trabalhador'), u.nome"
        )->fetchAll();
    }

    // Lista todos os usuários com um perfil específico, incluindo o e-mail do usuário vinculado.
    public static function listarPorPerfil(string $perfil): array
    {
        $st = db()->prepare('SELECT id, nome, email FROM usuarios WHERE perfil = ? ORDER BY nome');
        $st->execute([$perfil]);
        return $st->fetchAll();
    }

    // Lista todos os usuários com um perfil específico que não estão vinculados a nenhum cadastro (produtor, destinatário ou motorista).
    public static function listrarDisponiveis(string $perfil, string $tabela, string $campoNome): array
    {
        $st = db()->prepare(
            "SELECT u.id, u.nome, u.email, c.$campoNome AS vinculo
             FROM usuarios u
             LEFT JOIN $tabela c ON c.usuario_id = u.id
             WHERE u.perfil = ? AND c.usuario_id IS NULL
             ORDER BY u.nome"
        );
        $st->execute([$perfil]);
        return $st->fetchAll();
    }

    // Cria o usuário e o cadastro vinculado (motorista / produtor / destinatário)
    public static function criar(
        string $nome,
        string $email,
        string $senha,
        ?string $perfil = null,
        string $telefone = '',
        string $cpfCnpj = '',
        array $extras = []
    ): int {
        if ($perfil === null) {
            $perfil = self::total() === 0 ? 'admin' : 'trabalhador';
        }

        $pdo = db();
        $pdo->beginTransaction();

        // Insere o usuário na tabela de usuários com os dados fornecidos, incluindo a senha criptografada.
        try {
            $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, telefone, cpf_cnpj) VALUES (?,?,?,?,?,?)')
                ->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $perfil, $telefone ?: null, $cpfCnpj ?: null]);

            $id = (int) $pdo->lastInsertId();

            self::sincronizarCadastro($id);

            if ($extras) {
                self::atualizarCadastroVinculado($id, $nome, $telefone ?: null, $cpfCnpj ?: null, $extras);
            }

            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // Atualiza os dados do usuário e mantém os cadastros vinculados sincronizados.
    public static function atualizar(
        int $id,
        string $nome,
        string $email,
        string $perfil,
        ?string $senha = null,
        string $telefone = '',
        string $cpfCnpj = '',
        array $extras = []
    ): void {
        $tel = $telefone ?: null;
        $doc = $cpfCnpj ?: null;

        // Atualiza os dados do usuário na tabela de usuários, incluindo a senha se fornecida.
        if ($senha !== null && $senha !== '') {
            db()->prepare('UPDATE usuarios SET nome = ?, email = ?, perfil = ?, telefone = ?, cpf_cnpj = ?, senha_hash = ? WHERE id = ?')
                ->execute([$nome, $email, $perfil, $tel, $doc, password_hash($senha, PASSWORD_DEFAULT), $id]);
        } else {
            db()->prepare('UPDATE usuarios SET nome = ?, email = ?, perfil = ?, telefone = ?, cpf_cnpj = ? WHERE id = ?')
                ->execute([$nome, $email, $perfil, $tel, $doc, $id]);
        }

        self::sincronizarCadastro($id);
        self::atualizarCadastroVinculado($id, $nome, $tel, $doc, $extras);
    }

    // Exclui um usuário e o cadastro vinculado (motorista / produtor / destinatário)
    public static function atualizarSenha(int $id, string $senha): void
    {
        db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
            ->execute([password_hash($senha, PASSWORD_DEFAULT), $id]);
    }

    // Exclui um usuário e o cadastro vinculado (motorista / produtor / destinatário)
    public static function excluir(int $id): void
    {
        db()->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$id]);
    }

    // Garante que produtor / motorista / recebedor tenha um cadastro vinculado ao login.
    public static function sincronizarCadastro(int $id): void
    {
        $u = self::buscarPorId($id);
        if (!$u) {
            return;
        }
        $pdo = db();
        $doc = (string)($u['cpf_cnpj'] ?? '');

        // Cria o cadastro vinculado se não existir, com os dados básicos do usuário.
        if ($u['perfil'] === 'produtor' && !self::temCadastro('produtores', $id)) {
            $pdo->prepare('INSERT INTO produtores (usuario_id, produtor, cpf_cnpj) VALUES (?,?,?)')
                ->execute([$id, $u['nome'], $doc ?: null]);
        } elseif ($u['perfil'] === 'destinatario' && !self::temCadastro('destinatarios', $id)) {
            $pdo->prepare('INSERT INTO destinatarios (usuario_id, estabelecimento, proprietario, cpf_cnpj) VALUES (?,?,?,?)')
                ->execute([$id, $u['nome'], $u['nome'], $doc ?: null]);
        } elseif ($u['perfil'] === 'motorista' && !self::temCadastro('motoristas', $id)) {
            $cpf = \App\Helpers\Helper::cpfValido($doc) ? $doc : null;
            $pdo->prepare('INSERT INTO motoristas (usuario_id, nome, cpf, telefone) VALUES (?,?,?,?)')
                ->execute([$id, $u['nome'], $cpf, $u['telefone'] ?: null]);
        }
    }

    // Mantém os dados sincronizados nas tabelas filhas após uma edição.
    // COALESCE garante que campos não enviados não apaguem o que já existe.
    private static function atualizarCadastroVinculado(
        int $id,
        string $nome,
        ?string $telefone,
        ?string $doc,
        array $extras = []
    ): void {
        $u = self::buscarPorId($id);
        if (!$u) {
            return;
        }

        $pdo = db();

        // Atualiza os dados do cadastro vinculado (motorista / produtor / destinatário) com os novos valores fornecidos, mantendo os campos existentes se não forem fornecidos novos valores.
        if ($u['perfil'] === 'motorista') {
            $cpf = \App\Helpers\Helper::cpfValido((string) $doc) ? $doc : null;

            $pdo->prepare(
                'UPDATE motoristas
                 SET nome = ?, cpf = ?, telefone = ?,
                     cnh = COALESCE(?, cnh),
                     placa_veiculo = COALESCE(?, placa_veiculo),
                     modelo_veiculo = COALESCE(?, modelo_veiculo)
                 WHERE usuario_id = ?'
            )->execute([
                $nome,
                $cpf,
                $telefone,
                ($extras['cnh'] ?? '') ?: null,
                ($extras['placa_veiculo'] ?? '') ?: null,
                ($extras['modelo_veiculo'] ?? '') ?: null,
                $id,
            ]);

        } elseif ($u['perfil'] === 'produtor') {
            $pdo->prepare(
                'UPDATE produtores
                 SET produtor = ?, cpf_cnpj = ?,
                     uep = COALESCE(?, uep),
                     codigo_uep = COALESCE(?, codigo_uep),
                     localizacao = COALESCE(?, localizacao)
                 WHERE usuario_id = ?'
            )->execute([
                $nome,
                $doc,
                ($extras['uep'] ?? '') ?: null,
                ($extras['codigo_uep'] ?? '') ?: null,
                ($extras['localizacao'] ?? '') ?: null,
                $id,
            ]);

        // Atualiza o campo "numero_uep" na tabela de produtores, se fornecido nos extras.
        } elseif ($u['perfil'] === 'destinatario') {
            $pdo->prepare(
                'UPDATE destinatarios
                 SET estabelecimento = ?, cpf_cnpj = ?,
                     proprietario = COALESCE(?, proprietario),
                     codigo_oficial = COALESCE(?, codigo_oficial),
                     municipio = COALESCE(?, municipio),
                     localizacao = COALESCE(?, localizacao)
                 WHERE usuario_id = ?'
            )->execute([
                $nome,
                $doc,
                ($extras['proprietario'] ?? '') ?: null,
                ($extras['codigo_oficial'] ?? '') ?: null,
                ($extras['municipio'] ?? '') ?: null,
                ($extras['localizacao_destinatario'] ?? '') ?: null,
                $id,
            ]);
        }
    }

    // Verifica se um usuário já possui um cadastro vinculado (motorista / produtor / destinatário) na tabela correspondente.
    private static function temCadastro(string $tabela, int $usuarioId): bool
    {
        $st = db()->prepare("SELECT id FROM $tabela WHERE usuario_id = ? LIMIT 1");
        $st->execute([$usuarioId]);
        return (bool)$st->fetch();
    }

    // ---------- Recuperação de senha ----------
    public static function criarTokenRecuperacao(int $usuarioId, string $token): void
    {
        db()->prepare('INSERT INTO recuperacao_senha (usuario_id, token, expira_em) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))')
            ->execute([$usuarioId, hash('sha256', $token)]);
    }

    // Busca um token de recuperação de senha válido, retornando null se não encontrado ou expirado.
    public static function buscarTokenValido(string $token): ?array
    {
        if ($token === '') {
            return null;
        }
        $st = db()->prepare('SELECT * FROM recuperacao_senha WHERE token = ? AND expira_em > NOW()');
        $st->execute([hash('sha256', $token)]);
        return $st->fetch() ?: null;
    }

    // Verifica se o usuário fez um pedido de recuperação de senha recentemente (nos últimos 60 segundos).
    public static function pedidoRecente(int $usuarioId): bool
    {
        $st = db()->prepare('SELECT id FROM recuperacao_senha WHERE usuario_id = ? AND criado_em > (NOW() - INTERVAL 60 SECOND) LIMIT 1');
        $st->execute([$usuarioId]);
        return (bool)$st->fetch();
    }
    
    // Exclui todos os tokens de recuperação de senha de um usuário, garantindo que não haja tokens ativos após a alteração da senha.
    public static function apagarTokens(int $usuarioId): void
    {
        db()->prepare('DELETE FROM recuperacao_senha WHERE usuario_id = ?')->execute([$usuarioId]);
    }
}