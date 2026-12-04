<?php

namespace App\Controllers;

use App\Helpers\Helper;
use App\Models\Cadastro;
use App\Models\Motorista;
use App\Models\Nota;
use Dompdf\Dompdf;
use Dompdf\Options;

// Controlador responsável pelas ações do motorista.
class MotoristaController
{
    // Verifica se a data está no formato correto (AAAA-MM-DD).
    private function dataValida(string $v): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    }

    // Busca o cadastro de produtor ligado ao usuário logado.
    private function meuProdutor(): ?array
    {
        foreach (Cadastro::listar('produtores') as $p) {
            if ((int)$p['usuario_id'] === Helper::usuarioId()) {
                return $p;
            }
        }

        return null;
    }

    // Exibe a lista de notas com os filtros disponíveis.
    public function index(): void
    {
        $admin = Helper::ehAdmin();

        // Organiza os filtros recebidos pela URL.
        $filtros = [
            'q'         => trim($_GET['q'] ?? ''),
            'status'    => $_GET['status'] ?? '',
            'de'        => $this->dataValida($_GET['de'] ?? ''),
            'ate'       => $this->dataValida($_GET['ate'] ?? ''),
            'motorista' => $admin ? ($_GET['motorista'] ?? '') : '',
        ];

        // Busca as notas e envia os dados para a tela.
        Helper::render('notas/lista', [
            'notas'      => Nota::listar(Helper::perfil(), Helper::usuarioId(), $filtros),
            'filtros'    => $filtros,
            'motoristas' => $admin ? Motorista::listar() : [],
            'msg'        => $_GET['msg'] ?? '',
        ]);
    }

    // Exibe os detalhes de uma nota sem permitir edição.
    public function ver(): void
    {
        $nota = Nota::buscar(
            (int)($_GET['id'] ?? 0),
            Helper::perfil(),
            Helper::usuarioId()
        );

        // Retorna erro caso a nota não seja encontrada.
        if (!$nota) {
            http_response_code(404);
            exit('Nota não encontrada.');
        }

        // Envia os dados da nota e os resumos para a visualização.
        Helper::render('notas/ver', [
            'n'             => $nota,
            'transporte'    => Nota::resumoTransporte($nota),
            'recebimento'   => Nota::resumoRecebimento($nota),
            'rotaMaps'      => Helper::urlRotaMaps($nota),
            'camposDestino' => Nota::CAMPOS_DESTINO,
            'camposOrigem'  => Nota::CAMPOS_ORIGEM,
            'msg'           => $_GET['msg'] ?? '',
            'erro'          => $_GET['erro'] ?? '',
        ]);
    }

    // Lê os dados do formulário, valida e prepara as informações para salvar.
    private function coletar(string $perfil, ?array $meuProdutor, ?array $existente): array
    {
        $erros = [];
        $admin = $perfil === 'admin';
        $bruto = [];

        // Recebe os campos enviados pelo formulário.
        foreach (array_merge(array_keys(Nota::todosCampos()), Nota::CAMPOS_EXTRAS) as $c) {
            $bruto[$c] = trim((string)($_POST[$c] ?? ''));
        }

        // Separa os campos que serão utilizados no cadastro.
        $dados = [];

        foreach (array_keys(Nota::todosCampos()) as $c) {
            $dados[$c] = $bruto[$c];
        }

        // Valida e formata os CPF/CNPJ da origem e do destino.
        foreach (['destino_cpf_cnpj' => 'do destino', 'origem_cpf_cnpj' => 'da origem'] as $c => $onde) {
            if ($dados[$c] !== '') {
                if (Helper::cpfCnpjValido($dados[$c])) {
                    $dados[$c] = Helper::formatarCpfCnpj($dados[$c]);
                } else {
                    $erros[] = "O CPF/CNPJ $onde é inválido.";
                }
            }
        }

        // Define os status permitidos conforme o perfil do usuário.
        $permitidos = $admin ? array_keys(Nota::STATUS) : ['rascunho', 'emitida'];

        if (in_array($bruto['status'], $permitidos, true)) {
            $dados['status'] = $bruto['status'];
        } else {
            $dados['status'] = $existente['status'] ?? 'emitida';
        }

        // Define o número da GTA, limitado a 30 caracteres.
        $dados['gta_numero'] = $bruto['gta_numero'] !== ''
            ? mb_substr($bruto['gta_numero'], 0, 30)
            : null;

        // Exige o número da GTA quando a nota for emitida.
        if ($dados['status'] === 'emitida' && $dados['gta_numero'] === null) {
            $erros[] = 'Informe o número da GTA para emitir a nota.';
        }

        // Define o produtor vinculado à nota.
        $dados['produtor_id'] = null;

        if ($admin) {
            if (
                $bruto['produtor_id'] !== '' &&
                Cadastro::buscar('produtores', (int)$bruto['produtor_id'])
            ) {
                $dados['produtor_id'] = (int)$bruto['produtor_id'];
            }
        } elseif ($meuProdutor) {
            $dados['produtor_id'] = (int)$meuProdutor['id'];
        }

        // Verifica e define o destinatário da nota.
        $dados['destinatario_id'] = null;

        if (
            $bruto['destinatario_id'] !== '' &&
            Cadastro::buscar('destinatarios', (int)$bruto['destinatario_id'])
        ) {
            $dados['destinatario_id'] = (int)$bruto['destinatario_id'];
        }

        // Busca e define o motorista vinculado.
        $dados['motorista_id'] = null;
        $mot = null;

        if ($bruto['motorista_id'] !== '') {
            $mot = Motorista::buscar((int)$bruto['motorista_id']);

            if ($mot) {
                $dados['motorista_id'] = (int)$mot['id'];
            }
        }

        // Exige destinatário e motorista para notas emitidas por produtores.
        if (!$admin && $dados['status'] === 'emitida') {
            if (!$dados['destinatario_id']) {
                $erros[] = 'Escolha o destinatário (recebedor) cadastrado, senão ele não conseguirá ver nem dar baixa na nota.';
            }

            if (!$dados['motorista_id']) {
                $erros[] = 'Escolha o motorista cadastrado, senão ele não conseguirá ver a nota nem a rota.';
            }
        }

        // Prepara as informações relacionadas ao transporte.
        $dados['especie'] = $bruto['especie'] !== '' ? $bruto['especie'] : null;

        $dados['motorista'] = $bruto['motorista'] !== ''
            ? $bruto['motorista']
            : ($mot['nome'] ?? null);

        // Verifica se a quantidade de animais é um número inteiro positivo.
        $dados['quantidade'] = null;

        if ($bruto['quantidade'] !== '') {
            if (ctype_digit($bruto['quantidade']) && (int)$bruto['quantidade'] > 0) {
                $dados['quantidade'] = (int)$bruto['quantidade'];
            } else {
                $erros[] = 'A quantidade de animais deve ser um número inteiro maior que zero.';
            }
        }

        // Confere se a finalidade informada existe nas opções cadastradas.
        $dados['finalidade'] = isset(Nota::FINALIDADES[$bruto['finalidade']])
            ? $bruto['finalidade']
            : null;

        // Valida e converte a data e hora de saída.
        $dados['data_saida'] = null;

        if ($bruto['data_saida'] !== '') {
            $dt = \DateTime::createFromFormat(
                'Y-m-d\TH:i',
                str_replace(' ', 'T', substr($bruto['data_saida'], 0, 16))
            );

            if ($dt) {
                $dados['data_saida'] = $dt->format('Y-m-d H:i:00');
            } else {
                $erros[] = 'A data e hora da saída são inválidas.';
            }
        }

        // Normaliza e valida a placa do veículo.
        $dados['placa'] = null;

        $placa = Helper::normalizarPlaca(
            $bruto['placa'] !== '' ? $bruto['placa'] : ($mot['placa_veiculo'] ?? '')
        );

        if ($placa !== '') {
            if (Helper::placaValida($placa)) {
                $dados['placa'] = $placa;
            } else {
                $erros[] = 'A placa é inválida (use o formato ABC1234 ou ABC1D23).';
            }
        }

        // Valida a data de validade da nota.
        $dados['validade'] = null;

        if ($bruto['validade'] !== '') {
            $d = \DateTime::createFromFormat('Y-m-d', $bruto['validade']);

            if ($d && $d->format('Y-m-d') === $bruto['validade']) {
                $dados['validade'] = $bruto['validade'];
            } else {
                $erros[] = 'A data de validade é inválida.';
            }
        }

        // Verifica se a validade não é anterior à data de saída.
        if (
            $dados['validade'] &&
            $dados['data_saida'] &&
            $dados['validade'] < substr($dados['data_saida'], 0, 10)
        ) {
            $erros[] = 'A validade não pode ser anterior à data de saída.';
        }

        // Prepara os endereços ou coordenadas usados na rota do Google Maps.
        foreach (['origem_localizacao', 'destino_localizacao'] as $c) {
            $dados[$c] = $bruto[$c] !== ''
                ? mb_substr($bruto[$c], 0, 255)
                : null;
        }

        // Retorna os dados preparados, os erros e os valores originais.
        return [$dados, $erros, $bruto];
    }

    // Abre o formulário para criar ou editar uma nota.
    public function form(): void
    {
        $perfil = Helper::perfil();
        $uid    = Helper::usuarioId();
        $admin  = Helper::ehAdmin();
        $id     = (int)($_GET['id'] ?? 0);
        $erros  = [];

        // Busca o cadastro do produtor quando o usuário não é administrador.
        $meuProdutor = null;

        if (!$admin) {
            $meuProdutor = $this->meuProdutor();

            if (!$meuProdutor) {
                Helper::redirecionar('notas', [
                    'msg' => 'Seu usuário ainda não está ligado a um cadastro de produtor. Peça ao administrador para vincular.'
                ]);
            }
        }

        // Inicializa os campos da nota e define o status inicial.
        $nota = array_fill_keys(
            array_merge(array_keys(Nota::todosCampos()), Nota::CAMPOS_EXTRAS),
            ''
        );

        $nota['status'] = 'emitida';

        $existente = null;

        if ($id) {
            // Busca a nota existente e verifica se o usuário pode acessá-la.
            $existente = Nota::buscar($id, $perfil, $uid);

            if (!$existente) {
                http_response_code(404);
                exit('Nota não encontrada.');
            }

            // Verifica se a nota ainda permite edição.
            if (!Nota::podeEditar($existente, $perfil)) {
                Helper::redirecionar('nota-ver', [
                    'id' => $id,
                    'erro' => 'Esta nota não pode mais ser editada (status: ' .
                        (Nota::STATUS[$existente['status']] ?? $existente['status']) . ').'
                ]);
            }

            $nota = $existente;
        } elseif ($meuProdutor) {
            // Preenche a origem com os dados do produtor logado.
            foreach (Cadastro::TIPOS['produtores']['mapa'] as $campoCadastro => $campoNota) {
                $nota[$campoNota] = (string)($meuProdutor[$campoCadastro] ?? '');
            }

            $nota['produtor_id'] = $meuProdutor['id'];
        }

        // Processa o formulário quando os dados são enviados.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();

            [$dados, $erros, $bruto] = $this->coletar($perfil, $meuProdutor, $existente);

            // Salva os dados somente se não houver erros.
            if (!$erros) {
                if ($id) {
                    Nota::atualizar($id, $dados);
                    $msg = 'Nota atualizada.';
                } else {
                    Nota::criar($uid, $dados);
                    $msg = 'Nota criada.';
                }

                Helper::redirecionar('notas', ['msg' => $msg]);
            }

            // Mantém os valores digitados caso ocorram erros.
            $nota = array_merge($nota, $bruto);
        }

        // Envia os dados necessários para exibir o formulário.
        Helper::render('notas/form', [
            'id'            => $id,
            'nota'          => $nota,
            'erros'         => $erros,
            'admin'         => $admin,
            'msg'           => $_GET['msg'] ?? '',
            'camposDestino' => Nota::CAMPOS_DESTINO,
            'camposOrigem'  => Nota::CAMPOS_ORIGEM,
            'status'        => $admin
                ? Nota::STATUS
                : array_intersect_key(Nota::STATUS, ['rascunho' => 1, 'emitida' => 1]),
            'produtores'    => $admin ? Cadastro::paraSelecao('produtores') : [],
            'destinatarios' => Cadastro::paraSelecao('destinatarios'),
            'motoristas'    => Motorista::paraSelecao(),
        ]);
    }

    // Exclui uma nota após verificar a permissão do usuário.
    public function excluir(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();

            $n = Nota::buscar(
                (int)($_POST['id'] ?? 0),
                Helper::perfil(),
                Helper::usuarioId()
            );

            // Confere se a nota pode ser excluída pelo perfil atual.
            if ($n && Nota::podeExcluir($n, Helper::perfil())) {
                Nota::excluir((int)$n['id']);
                Helper::redirecionar('notas', ['msg' => 'Nota excluída.']);
            }

            Helper::redirecionar('notas', [
                'msg' => 'Você não pode excluir esta nota (produtores só excluem rascunhos).'
            ]);
        }

        Helper::redirecionar('notas');
    }

    // Duplica uma nota existente como rascunho para edição.
    public function duplicar(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();

            $novo = Nota::duplicar(
                (int)($_POST['id'] ?? 0),
                Helper::perfil(),
                Helper::usuarioId()
            );

            if ($novo) {
                Helper::redirecionar('nota-form', [
                    'id' => $novo,
                    'msg' => 'Nota duplicada como rascunho. Revise os dados e salve.'
                ]);
            }
        }

        Helper::redirecionar('notas', ['msg' => 'Não foi possível duplicar a nota.']);
    }

    // Atualiza rapidamente o status de uma nota.
    public function status(): void
    {
        $id = (int)($_POST['id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Helper::csrfCheck();

            $novoStatus = $_POST['status'] ?? '';

            // Impede a emissão da nota sem o número da GTA.
            if ($novoStatus === 'emitida') {
                $n = Nota::buscar($id, Helper::perfil(), Helper::usuarioId());

                if ($n && trim((string)($n['gta_numero'] ?? '')) === '') {
                    Helper::redirecionar('nota-ver', [
                        'id'   => $id,
                        'erro' => 'Informe o número da GTA antes de emitir a nota.',
                    ]);
                }
            }

            Nota::atualizarStatus($id, $novoStatus);

            Helper::redirecionar('nota-ver', [
                'id' => $id,
                'msg' => 'Status atualizado.'
            ]);
        }

        Helper::redirecionar('notas');
    }

    // Registra a confirmação de recebimento da nota pelo destinatário.
    public function baixa(): void
    {
        $id = (int)($_POST['id'] ?? 0);

        // Permite a baixa somente por requisição POST.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Helper::redirecionar('notas');
        }

        Helper::csrfCheck();

        // Busca a nota e verifica se o usuário tem acesso a ela.
        $n = Nota::buscar($id, Helper::perfil(), Helper::usuarioId());

        if (!$n) {
            http_response_code(404);
            exit('Nota não encontrada.');
        }

        // Verifica se o status atual permite registrar o recebimento.
        if (!Nota::podeDarBaixa($n, Helper::perfil())) {
            Helper::redirecionar('nota-ver', [
                'id' => $id,
                'erro' => 'Não é possível dar baixa nesta nota (status atual: ' .
                    (Nota::STATUS[$n['status']] ?? $n['status']) . ').'
            ]);
        }

        // Valida a quantidade de animais recebidos.
        $qtd = trim($_POST['quantidade'] ?? '');
        $quantidade = null;

        if ($qtd !== '') {
            if (!ctype_digit($qtd) || (int)$qtd < 0) {
                Helper::redirecionar('nota-ver', [
                    'id' => $id,
                    'erro' => 'A quantidade recebida deve ser um número inteiro.'
                ]);
            }

            $quantidade = (int)$qtd;
        }

        // Limita a observação a 255 caracteres.
        $obs = mb_substr(trim($_POST['obs'] ?? ''), 0, 255);

        // Registra a baixa e atualiza o status da nota.
        Nota::darBaixa($id, Helper::usuarioId(), $quantidade, $obs);

        Helper::redirecionar('nota-ver', [
            'id' => $id,
            'msg' => 'Baixa registrada: nota marcada como entregue.'
        ]);
    }

    // Gera o PDF de uma nota específica.
    public function pdf(): void
    {
        $lista = Nota::buscarParaPdf(
            [(int)($_GET['id'] ?? 0)],
            Helper::perfil(),
            Helper::usuarioId()
        );

        if (!$lista) {
            http_response_code(404);
            exit('Nota não encontrada.');
        }

        $this->gerarPdf(
            $lista,
            'nota-' . Helper::numeroArquivo($lista[0]) . '.pdf'
        );
    }

    // Gera um PDF com várias notas selecionadas na lista.
    public function pdfLote(): void
    {
        $ids = $_GET['ids'] ?? [];

        // Verifica se existem notas selecionadas.
        if (!is_array($ids) || !$ids) {
            Helper::redirecionar('notas', [
                'msg' => 'Marque pelo menos uma nota para gerar o PDF.'
            ]);
        }

        // Busca as notas selecionadas, limitando a consulta a 100 registros.
        $lista = Nota::buscarParaPdf(
            array_slice($ids, 0, 100),
            Helper::perfil(),
            Helper::usuarioId()
        );

        if (!$lista) {
            http_response_code(404);
            exit('Nenhuma nota encontrada.');
        }

        $this->gerarPdf($lista, 'notas-' . date('Ymd-His') . '.pdf');
    }

    // Monta o documento e gera o arquivo PDF.
    private function gerarPdf(array $lista, string $nomeArquivo): void
    {
        // Verifica se as dependências do Dompdf estão instaladas.
        $autoload = BASE_PATH . '/vendor/autoload.php';

        if (!file_exists($autoload)) {
            exit('Dompdf não instalado. Abra o terminal na pasta do projeto e rode: composer install');
        }

        require_once $autoload;

        // Captura o HTML da tela que será convertida em PDF.
        $html = Helper::capturar('notas/pdf', [
            'lista'         => $lista,
            'camposDestino' => Nota::CAMPOS_DESTINO,
            'camposOrigem'  => Nota::CAMPOS_ORIGEM,
        ]);

        // Configura as opções de geração do PDF.
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        // Cria o PDF, define o formato da página e gera o arquivo.
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        // Exibe o PDF ou inicia o download conforme o parâmetro recebido.
        $pdf->stream($nomeArquivo, [
            'Attachment' => isset($_GET['baixar'])
        ]);
    }
}