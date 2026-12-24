<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Services\ReleveService;
use Illuminate\Http\Request;

class ReleveController extends Controller
{
    /** Compare le relevé aux paiements. Le fichier n'est pas gardé et aucun paiement n'est modifié. */
    public function verifier(Request $r, ReleveService $service)
    {
        $r->validate(['releve' => 'required|file|extensions:xlsx,csv,txt|max:5120'],
            ['releve.*' => 'Choisissez un fichier Excel (.xlsx) ou CSV de 5 Mo au plus.']);
        $resultat = $service->comparer($r->file('releve'));

        $total = count($resultat['lignes']);
        $conformes = count(array_filter($resultat['lignes'], fn ($l) => $l['statut'] === 'conforme'));
        Journal::noter('paiements', 'verification', "Relevé de la banque vérifié : $conformes conforme(s), "
            .($total - $conformes).' à contrôler');

        return $resultat;
    }
}
