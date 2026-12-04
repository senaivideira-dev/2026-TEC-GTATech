<?php
namespace App\Controllers;

use App\Helpers\Helper;
use App\Models\Nota;

class DashboardController
{
    // Carrega os dados do painel principal.
    public function index(): void
    {
        // Obtém o perfil e o ID do usuário logado.
        $perfil = Helper::perfil();
        $uid    = Helper::usuarioId();

        // Busca os totais das notas conforme o usuário e seu perfil.
        Helper::render('dashboard/painel', [
            'total'      => Nota::total($perfil, $uid),
            'andamento'  => Nota::totalPorStatus($perfil, $uid, ['emitida', 'em_transito']),
            'entregues'  => Nota::totalPorStatus($perfil, $uid, ['entregue', 'concluida']),
            'vencidas'   => Nota::totalVencidas($perfil, $uid),
            'divergencias' => Nota::totalDivergencias($perfil, $uid),
            'proximasVencer' => Nota::proximasVencer($perfil, $uid, 7),
            'recentes'   => Nota::recentes($perfil, $uid, 5),
        ]);
    }
}
