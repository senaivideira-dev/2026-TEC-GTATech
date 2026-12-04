<?php
namespace App\Controllers;

use App\Helpers\Helper;
use App\Models\Nota;
use App\Models\Usuario;

// Cadastro de usuários do sistema (somente admin; a rota já exige)
class UsuarioController
{
    // Exibe a lista de usuários cadastrados.
    public function index(): void
    {
        // Busca todos os usuários cadastrados para exibir na tela.
        Helper::render('usuarios/todos', [
            'usuarios' => Usuario::listarTodos(),
            'msg'      => $_GET['msg'] ?? '',
            'erro'     => $_GET['erro'] ?? '',
            'meuId'    => Helper::usuarioId(),
        ]);
    }

    // Abre o formulário para cadastrar ou editar um usuário.
    public function form(): void
    {
        // Recupera o ID do usuário a ser editado, se houver.
        $id        = (int)($_GET['id'] ?? 0);
        $existente = null;
        $usuario   = ['nome' => '', 'email' => '', 'perfil' => 'produtor', 'telefone' => '', 'cpf_cnpj' => ''];
        $erro      = '';

        // Se houver ID, busca os dados do usuário para edição.
        if ($id) {
            $existente = Usuario::buscarPorId($id);

            // Retorna erro 404 caso o usuário não exista.
            if (!$existente) {
                http_response_code(404);
                exit('Usuário não encontrado.');
            }
            // Preenche o formulário com os dados encontrados.
            $usuario = $existente;
        }

        // Se o formulário foi enviado, processa os dados recebidos.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Verifica o token de segurança contra CSRF.   
        Helper::csrfCheck();

            // Recupera os dados do formulário e remove espaços desnecessários.
            $nome     = trim($_POST['nome'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $perfil   = $_POST['perfil'] ?? '';
            $senha    = $_POST['senha'] ?? '';
            $telefone = trim($_POST['telefone'] ?? '');
            $doc      = trim($_POST['cpf_cnpj'] ?? '');
            $usuario  = ['nome' => $nome, 'email' => $email, 'perfil' => $perfil, 'telefone' => $telefone, 'cpf_cnpj' => $doc];

            // Valida os dados recebidos do formulário.
            if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erro = 'Preencha o nome e um e-mail válido.';
            } elseif (!isset(Usuario::PERFIS[$perfil])) {
                $erro = 'Escolha um perfil válido.';
            } elseif (Usuario::emailEmUso($email, $id)) {
                $erro = 'Este e-mail já está cadastrado.';
            } elseif ($doc !== '' && !Helper::cpfCnpjValido($doc)) {
                $erro = 'O CPF/CNPJ é inválido.';
            } elseif ($telefone !== '' && !in_array(strlen(Helper::somenteDigitos($telefone)), [10, 11], true)) {
                $erro = 'O telefone deve ter DDD + número (10 ou 11 dígitos).';
            } elseif (!$id && strlen($senha) < 6) {
                $erro = 'A senha precisa ter pelo menos 6 caracteres.';
            } elseif ($id && $senha !== '' && strlen($senha) < 6) {
                $erro = 'A nova senha precisa ter pelo menos 6 caracteres.';
            } elseif ($id && $existente['perfil'] === 'admin' && $perfil !== 'admin' && Usuario::totalAdmins() <= 1) {
                $erro = 'O sistema precisa ter pelo menos um administrador.';
            } else {
                $doc      = $doc !== '' ? Helper::formatarCpfCnpj($doc) : '';
                $telefone = $telefone !== '' ? Helper::formatarTelefone($telefone) : '';

                // Prepara os dados extras para salvar o usuário, incluindo informações de motoristas, produtores e destinatários vinculados.
                $extras = [
                    'cnh'            => Helper::somenteDigitos($_POST['cnh'] ?? ''),
                    'placa_veiculo'  => Helper::normalizarPlaca($_POST['placa_veiculo'] ?? ''),
                    'modelo_veiculo' => trim($_POST['modelo_veiculo'] ?? ''),
                    'uep'            => trim($_POST['uep'] ?? ''),
                    'codigo_uep'     => trim($_POST['codigo_uep'] ?? ''),
                    'localizacao'    => trim($_POST['localizacao_produtor'] ?? ''),
                    'proprietario'   => trim($_POST['proprietario'] ?? ''),
                    'codigo_oficial' => trim($_POST['codigo_oficial'] ?? ''),
                    'municipio'      => trim($_POST['municipio'] ?? ''),
                    'localizacao_destinatario' => trim($_POST['localizacao_destinatario'] ?? ''),
                ];

                // Salva o usuário no banco de dados, criando ou atualizando conforme necessário.
                if ($id) {
                    Usuario::atualizar($id, $nome, $email, $perfil, $senha, $telefone, $doc, $extras);
                    $msg = 'Usuário atualizado.';
                } else {
                    Usuario::criar($nome, $email, $senha, $perfil, $telefone, $doc, $extras);
                    $msg = 'Usuário criado.';
                }
                // Redireciona para a lista de usuários após salvar.
                Helper::redirecionar('usuarios', ['msg' => $msg]);
            }
        }

        // Carrega os cadastros vinculados para preencher o formulário
        $motorista = $produtor = $destinatario = null;

        // Se o usuário estiver sendo editado, busca os cadastros vinculados a ele.
        if ($id) {
            $pdo = db();

            // Busca o cadastro de motorista vinculado ao usuário, se houver.
            $st = $pdo->prepare('SELECT * FROM motoristas WHERE usuario_id = ? LIMIT 1');
            $st->execute([$id]);
            $motorista = $st->fetch() ?: null;

            // Busca o cadastro de produtor vinculado ao usuário, se houver.
            $st = $pdo->prepare('SELECT * FROM produtores WHERE usuario_id = ? LIMIT 1');
            $st->execute([$id]);
            $produtor = $st->fetch() ?: null;

            // Busca o cadastro de destinatário vinculado ao usuário, se houver.
            $st = $pdo->prepare('SELECT * FROM destinatarios WHERE usuario_id = ? LIMIT 1');
            $st->execute([$id]);
            $destinatario = $st->fetch() ?: null;
        }

        // Renderiza o formulário de cadastro/edição de usuário, passando os dados necessários.
        Helper::render('usuarios/cadastro', [
            'id'           => $id,
            'usuario'      => $usuario,
            'motorista'    => $motorista,
            'produtor'     => $produtor,
            'destinatario' => $destinatario,
            'erro'         => $erro,
        ]);
    }

    // Exclui um usuário do sistema, garantindo que não seja o próprio usuário ou o último admin.
    public function excluir(): void
    {   
        // Permite a exclusão somente por requisições POST.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();

            // Recupera o ID do usuário a ser excluído e busca seus dados.
            $id = (int)($_POST['id'] ?? 0);
            $alvo = Usuario::buscarPorId($id);

            // Verifica se o usuário existe, se não é o próprio usuário e se não é o último admin antes de excluir.
            if (!$alvo) {
                Helper::redirecionar('usuarios', ['erro' => 'Usuário não encontrado.']);
            }
            // Impede que o usuário exclua a si mesmo ou que o último administrador seja removido do sistema.
            if ($id === Helper::usuarioId()) {
                Helper::redirecionar('usuarios', ['erro' => 'Você não pode excluir o seu próprio usuário.']);
            }
            // Impede que o último administrador seja removido do sistema.
            if ($alvo['perfil'] === 'admin' && Usuario::totalAdmins() <= 1) {
                Helper::redirecionar('usuarios', ['erro' => 'O sistema precisa ter pelo menos um administrador.']);
            }

            // Reatribui as notas criadas pelo usuário a ser excluído para o usuário atual e exclui o usuário.
            Nota::reatribuirCriador($id, Helper::usuarioId());
            Usuario::excluir($id);
            Helper::redirecionar('usuarios', ['msg' => 'Usuário excluído. O cadastro vinculado continua, só ficou sem login.']);
        }

        // Redireciona para a lista de usuários caso não seja uma requisição POST.
        Helper::redirecionar('usuarios');
    }

    // Exibe o formulário para alterar a senha de um usuário.
    public function senha(): void
    {   
        // Recupera o ID do usuário alvo da alteração de senha, seja via GET ou POST.
        $id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $alvo = Usuario::buscarPorId($id);
        
        // Se o usuário não for encontrado, retorna erro 404.
        if (!$alvo) {
            http_response_code(404);
            exit('Usuário não encontrado.');
        }

        // Define os destinos possíveis para redirecionamento após a alteração de senha.
        $destinos = [
            'usuarios'      => ['usuarios', []],
            'produtores'    => ['cadastros', ['tipo' => 'produtores']],
            'destinatarios' => ['cadastros', ['tipo' => 'destinatarios']],
            'motoristas'    => ['motoristas', []],
        ];

        // Determina o destino de retorno com base no parâmetro 'retorno' recebido via GET ou POST, garantindo que seja um destino válido.
        $retorno = (string)($_GET['retorno'] ?? $_POST['retorno'] ?? 'usuarios');
        if (!isset($destinos[$retorno])) {
            $retorno = 'usuarios';
        }
        [$rotaVolta, $paramsVolta] = $destinos[$retorno];

        $erro = '';
        
        // Se o formulário foi enviado via POST, processa a alteração de senha.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();
            $nova      = (string)($_POST['senha'] ?? '');
            $confirmar = (string)($_POST['confirma_senha'] ?? '');
            if (strlen($nova) < 6) {
                $erro = 'A nova senha precisa ter pelo menos 6 caracteres.';
            } elseif ($nova !== $confirmar) {
                $erro = 'As senhas não coincidem.';
            } else {
                Usuario::atualizarSenha($id, $nova);
                Helper::redirecionar($rotaVolta, $paramsVolta + ['msg' => 'Senha de ' . $alvo['nome'] . ' alterada.']);
            }
        }

        // Renderiza o formulário de alteração de senha, passando os dados necessários.
        Helper::render('usuarios/senha', [
            'alvo'    => $alvo,
            'retorno' => $retorno,
            'erro'    => $erro,
            'voltar'  => Helper::url($rotaVolta, $paramsVolta),
        ]);
    }
}