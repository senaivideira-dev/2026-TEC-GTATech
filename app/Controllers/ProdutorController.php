<?php
namespace App\Controllers;

use App\Helpers\Helper;
use App\Models\Cadastro;
use App\Models\Usuario;

// Cadastro de produtores (somente admin; a rota já exige)
class ProdutorController
{
    // Exibe a lista de produtores cadastrados.
    public function index(): void
    {
        Helper::render('produtores/lista', [
            'tipo'  => 'produtores',
            'cfg'   => Cadastro::TIPOS['produtores'],
            'itens' => Cadastro::listar('produtores'),
            'msg'   => $_GET['msg'] ?? '',
        ]);
    }

    // Abre o formulário para cadastrar ou editar um produtor.
    public function form(): void
    {
        // Recupera o ID recebido pela URL.
        $id = (int)($_GET['id'] ?? 0);

        // Define os campos vazios para um novo cadastro.
        $produtor = ['produtor' => '', 'cpf_cnpj' => '', 'uep' => '', 'codigo_uep' => '', 'numero_uep' => '', 'localizacao' => '', 'usuario_id' => null];
        
        // Se houver ID, busca os dados do produtor para edição.
        if ($id) {
            $existente = Cadastro::buscar('produtores', $id);
            
            // Retorna erro 404 caso o produtor não exista.
            if (!$existente) {
                http_response_code(404);
                exit('Produtor não encontrado.');
            }

            // Preenche o formulário com os dados encontrados.
            $produtor = $existente;
        }

        // Exibe o formulário com os dados e sem erros.
        $this->mostrar($id, $produtor, []);
    }

    // Recebe o formulário (POST). Se tiver erro, mostra o formulário de novo com as mensagens.
    public function salvar(): void
    {
        // Permite o salvamento somente por requisição POST.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Helper::redirecionar('produtores');
        }

        // Verifica o token de segurança contra CSRF.
        Helper::csrfCheck();

        // Recupera o ID e inicializa a lista de erros.
        $id    = (int)($_POST['id'] ?? 0);
        $erros = [];

        // Organiza e trata os dados recebidos do formulário.
        $p = [
            'produtor'    => trim($_POST['produtor'] ?? ''),
            'cpf_cnpj'    => trim($_POST['cpf_cnpj'] ?? ''),
            'uep'         => trim($_POST['uep'] ?? ''),
            'codigo_uep'  => trim($_POST['codigo_uep'] ?? ''),
            'numero_uep'  => trim($_POST['numero_uep'] ?? ''),
            'localizacao' => trim($_POST['localizacao'] ?? ''),
            'usuario_id'  => (int)($_POST['usuario_id'] ?? 0) ?: null,
        ];
        $reexibir = $p;   // o que a pessoa digitou, para mostrar de novo se houver erro

        // Verifica se o nome do produtor foi informado.
        if ($p['produtor'] === '') {
            $erros[] = 'Preencha o nome do produtor.';
        }

        // Valida e formata CPF ou CNPJ, quando informado.
        if ($p['cpf_cnpj'] !== '') {
            if (Helper::cpfCnpjValido($p['cpf_cnpj'])) {
                $p['cpf_cnpj'] = Helper::formatarCpfCnpj($p['cpf_cnpj']);
            } else {
                $erros[] = 'O CPF/CNPJ é inválido.';
            }
        }

        // Verifica se o usuário selecionado existe e possui o perfil de produtor.
        if ($p['usuario_id']) {
            $u = Usuario::buscarPorId($p['usuario_id']);
            if (!$u || $u['perfil'] !== 'produtor') {
                $erros[] = 'Escolha um usuário com o perfil Produtor.';
            // Verifica se o usuário já está vinculado a outro produtor.
                } elseif (Cadastro::usuarioJaVinculado('produtores', $p['usuario_id'], $id)) {
                $erros[] = 'Este usuário já está ligado a outro produtor.';
            }
        }

        // Se houver erros, retorna ao formulário mantendo os dados preenchidos.
        if ($erros) {
            $this->mostrar($id, array_merge($reexibir, ['id' => $id]), $erros);
            return;
        }

        // Atualiza o cadastro existente ou cria um novo.
        if ($id) {
            Cadastro::atualizar('produtores', $id, $p, $p['usuario_id']);
            $msg = 'Produtor atualizado.';
            
            // Cria um novo produtor quando não existe um ID.
            } else {
            Cadastro::criar('produtores', $p, $p['usuario_id']);
            $msg = 'Produtor cadastrado.';
        }
        // Redireciona para a lista de produtores após salvar.
        Helper::redirecionar('produtores', ['msg' => $msg]);
    }

    // Exclusão só por POST (com proteção), nunca por link
    public function excluir(): void
    {
        // Permite a exclusão somente por requisição POST.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();
            Cadastro::excluir('produtores', (int)($_POST['id'] ?? 0));
            Helper::redirecionar('produtores', ['msg' => 'Produtor excluído. As notas já criadas não mudam.']);
        }

        // Redireciona para a lista de produtores caso não seja uma requisição POST.
        Helper::redirecionar('produtores');
    }

    // Prepara os dados necessários para exibir o formulário.
    private function mostrar(int $id, array $produtor, array $erros): void
    {   
        // Busca os usuários disponíveis para vincular ao produtor.
        $usuarios = Usuario::listrarDisponiveis('produtor', 'produtores', 'produtor');

        // Na edição, o login que já está ligado a este produtor precisa continuar na lista
        // (ela só traz usuários livres; sem isso, salvar tiraria o login dele sem avisar).
        $atual   = $id ? Cadastro::buscar('produtores', $id) : null;
        $atualId = (int)($atual['usuario_id'] ?? 0);
        
        // Se o usuário vinculado ao produtor não estiver na lista de disponíveis, adiciona-o.
        if ($atualId && !in_array($atualId, array_map('intval', array_column($usuarios, 'id')), true)) {
            $ligado = Usuario::buscarPorId($atualId);
            if ($ligado) {
                array_unshift($usuarios, $ligado);
            }
        }

        // Envia os dados para a tela do formulário.
        Helper::render('produtores/form', [
            'tipo'     => 'produtores',
            'cfg'      => Cadastro::TIPOS['produtores'],
            'id'       => $id,
            'item'     => $produtor,
            'erros'    => $erros,
            'usuarios' => $usuarios,
        ]);
    }
}
