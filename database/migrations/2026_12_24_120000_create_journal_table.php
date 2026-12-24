<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('auteur');
            $t->string('module', 20)->index();
            $t->string('action', 20)->index();
            $t->string('description', 500);
            $t->json('changements')->nullable(); // [{champ, avant, apres}]
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->index();
        });

        // Les paiements déjà enregistrés ont un auteur et une date : on les reprend dans l'historique
        $lignes = [];
        $paiements = DB::table('paiements as p')
            ->join('etudiants as e', 'e.id', '=', 'p.etudiant_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('users as a', 'a.id', '=', 'p.annule_par')
            ->get(['p.*', 'e.nom', 'e.postnom', 'e.prenom', 'e.matricule', 'u.name as auteur', 'a.name as annulateur']);
        foreach ($paiements as $p) {
            $etudiant = implode(' ', array_filter([$p->nom, $p->postnom, $p->prenom]))." ($p->matricule)";
            $montant = rtrim(rtrim($p->montant, '0'), '.');
            $lignes[] = ['user_id' => $p->user_id, 'auteur' => $p->auteur, 'module' => 'paiements', 'action' => 'ajout',
                'description' => "Paiement enregistré : $montant $, bordereau $p->numero_bordereau, $etudiant",
                'created_at' => $p->created_at ?? $p->date_operation];
            if ($p->annule_le) {
                $lignes[] = ['user_id' => $p->annule_par, 'auteur' => $p->annulateur ?? 'Système', 'module' => 'paiements', 'action' => 'annulation',
                    'description' => mb_strimwidth("Paiement annulé : $montant $, bordereau $p->numero_bordereau, $etudiant. Raison : $p->motif_annulation", 0, 500, '…'),
                    'created_at' => $p->annule_le];
            }
        }
        usort($lignes, fn ($a, $b) => $a['created_at'] <=> $b['created_at']);
        foreach (array_chunk($lignes, 200) as $groupe) {
            DB::table('journal')->insert($groupe);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('journal');
    }
};
