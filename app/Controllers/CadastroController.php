<?php
namespace App\Controllers;

use App\Helpers\Helper;
use App\Models\Cadastro;
use App\Models\Usuario;

// Controlador responsável pelo gerenciamento de produtores e destinatários.
// O acesso a esses cadastros deve ser restrito ao administrador.
// O tipo de cadastro é identificado pelo parâmetro ?tipo=produtores|destinatarios.
class CadastroController
{
    // Identifica e valida o tipo de cadastro solicitado.
    private function tipo(): string
    {
        // Obtém o tipo pela URL (GET) ou pelo formulário (POST).
        // Caso não seja informado, utiliza produtores como padrão.
        $tipo = $_GET['tipo'] ?? $_POST['tipo'] ?? 'produtores';

        // Verifica se o tipo informado existe entre os cadastros permitidos.
        // Isso evita que valores arbitrários sejam utilizados nas operações.
        if (!isset(Cadastro::TIPOS[$tipo])) {
            http_response_code(404);
            exit('Cadastro não encontrado.');
        }
        return $tipo;
    }

    public function index(): void
    {
        $tipo = $this->tipo();
        Helper::render($tipo . '/lista', [
            'tipo'  => $tipo,
            'cfg'   => Cadastro::TIPOS[$tipo],
            'itens' => Cadastro::listar($tipo),
            'msg'   => $_GET['msg'] ?? '',
        ]);
    }

    // Exibe o formulário de cadastro ou edição.
    public function form(): void
    {
        $tipo  = $this->tipo();
        $cfg   = Cadastro::TIPOS[$tipo];
        $id    = (int)($_GET['id'] ?? 0);

        // Inicializa os campos do formulário vazios.
        $item  = array_fill_keys(array_keys($cfg['campos']), '');
        $item['usuario_id'] = null;
        $erros = [];
         
        // Se existir um ID, busca o registro para edição.
        if ($id) {
            $existente = Cadastro::buscar($tipo, $id);

            // Impede a edição de registros inexistentes.
            if (!$existente) {
                http_response_code(404);
                exit('Registro não encontrado.');
            }
            $item = $existente;
        }

        // Verifica se o formulário foi enviado pelo método POST.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();
            $dados = [];

            // Recupera e remove espaços desnecessários dos campos.
            foreach (array_keys($cfg['campos']) as $campo) {
                $dados[$campo] = trim((string)($_POST[$campo] ?? ''));
            }

            // Verifica se o campo principal obrigatório foi preenchido.
            $uid = (int)($_POST['usuario_id'] ?? 0);

            $item = array_merge($item, $dados, ['usuario_id' => $uid ?: null]);

            // Valida e formata CPF ou CNPJ, quando informado.
            if ($dados[$cfg['principal']] === '') {
                $erros[] = 'Preencha o campo "' . $cfg['campos'][$cfg['principal']] . '".';
            }

            // Valida e formata CPF ou CNPJ, quando informado.
            if ($dados['cpf_cnpj'] !== '') {
                if (Helper::cpfCnpjValido($dados['cpf_cnpj'])) {
                    $dados['cpf_cnpj'] = Helper::formatarCpfCnpj($dados['cpf_cnpj']);
                } else {
                    $erros[] = 'O CPF/CNPJ é inválido.';
                }
            }

            // Verifica se o usuário selecionado existe
            // e possui o perfil correspondente ao cadastro.
            if ($uid) {
                $u = Usuario::buscarPorId($uid);
                if (!$u || $u['perfil'] !== $cfg['perfil']) {
                    $erros[] = 'Escolha um usuário com o perfil "' . Usuario::PERFIS[$cfg['perfil']] . '".';
                
                // Impede que um mesmo usuário seja vinculado
                // a mais de um cadastro do mesmo tipo.
                } elseif (Cadastro::usuarioJaVinculado($tipo, $uid, $id)) {
                    $erros[] = 'Este usuário já está ligado a outro cadastro.';
                }
            }

            // Executa a operação somente se não existirem erros.
            if (!$erros) {
                $vinculo = $uid ?: null;
                // Atualiza o registro existente.
                if ($id) {
                    Cadastro::atualizar($tipo, $id, $dados, $vinculo);
                    $msg = $cfg['singular'] . ' atualizado.';
                // Cria um novo registro.
                } else {
                    Cadastro::criar($tipo, $dados, $vinculo);
                    $msg = $cfg['singular'] . ' cadastrado.';
                }

                // Redireciona para a listagem após salvar.
                Helper::redirecionar('cadastros', ['tipo' => $tipo, 'msg' => $msg]);
            }
        }


        // Renderiza o formulário e disponibiliza os dados
        // necessários para preenchimento e exibição dos erros.
        Helper::render($tipo . '/form', [
            'tipo'     => $tipo,
            'cfg'      => $cfg,
            'id'       => $id,
            'item'     => $item,
            'erros'    => $erros,
            'usuarios' => Usuario::listarDisponiveis($cfg['perfil'], $cfg['tabela'], (int)($item['usuario_id'] ?? 0)),
        ]);
    }

    // Exclui um produtor ou destinatário.
    public function excluir(): void
    {
        $tipo = $this->tipo();

        // Permite a exclusão somente por requisições POST.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();
            Cadastro::excluir($tipo, (int)($_POST['id'] ?? 0));
        }

        // Retorna à listagem após a operação.
        Helper::redirecionar('cadastros', ['tipo' => $tipo, 'msg' => 'Registro excluído.']);
    }
}