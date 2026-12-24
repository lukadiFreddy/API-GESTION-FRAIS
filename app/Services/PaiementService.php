<?php
namespace App\Services;

use App\Models\{AnneeAcademique, Etudiant, Frais, Journal, Message, Promotion, Repartition, User};

class PaiementService
{
    /** Postes dus pour une inscription, dans l'ordre de paiement (en centimes). */
    private function postes($inscription): array
    {
        $montants = Frais::where('annee_academique_id', $inscription->annee_academique_id)
            ->where('promotion_id', $inscription->promotion_id)
            ->pluck('montant', 'type');
        $entree = $inscription->statut === 'nouveau' ? 'inscription' : 'reinscription';

        $postes = [];
        foreach ([$entree, 'tranche1', 'tranche2'] as $type) {
            $postes[$type] = (int) round(($montants[$type] ?? 0) * 100);
        }
        return $postes;
    }

    private function inscriptions(Etudiant $etudiant)
    {
        return $etudiant->inscriptions()->with('annee', 'promotion')->get()
            ->sortBy('annee.libelle')->values();
    }

    /** Refait toute la répartition : l'excédent passe à l'année suivante. */
    public function recalculer(Etudiant $etudiant): void
    {
        Repartition::whereIn('paiement_id', $etudiant->paiements()->pluck('id'))->delete();

        $restes = [];
        foreach ($this->inscriptions($etudiant) as $i) {
            foreach ($this->postes($i) as $type => $du) {
                $restes[] = ['inscription_id' => $i->id, 'type' => $type, 'reste' => $du];
            }
        }

        foreach ($etudiant->paiements()->whereNull('annule_le')->orderBy('id')->get() as $p) {
            $disponible = (int) round($p->montant * 100);
            foreach ($restes as &$poste) {
                $part = min($disponible, $poste['reste']);
                if ($part <= 0) continue;
                Repartition::create([
                    'paiement_id' => $p->id,
                    'inscription_id' => $poste['inscription_id'],
                    'type' => $poste['type'],
                    'montant' => $part / 100,
                ]);
                $poste['reste'] -= $part;
                $disponible -= $part;
            }
            unset($poste);
        }
    }

    /** Change les montants d'une promotion pour une année, puis refait les soldes de ses étudiants. */
    public function fixerMontants(int $anneeId, int $promotionId, array $montants): void
    {
        $avant = Frais::where('annee_academique_id', $anneeId)->where('promotion_id', $promotionId)
            ->pluck('montant', 'type')->map(fn ($m) => (float) $m)->all();
        foreach ($montants as $type => $montant) {
            Frais::updateOrCreate(
                ['annee_academique_id' => $anneeId, 'promotion_id' => $promotionId, 'type' => $type],
                ['montant' => $montant]);
        }

        $changements = Journal::comparer($avant, array_map(floatval(...), $montants), ['inscription' => 'Inscription',
            'reinscription' => 'Réinscription', 'tranche1' => '1re tranche', 'tranche2' => '2e tranche']);
        if ($changements) {
            $promotion = Promotion::find($promotionId)->code.', '.AnneeAcademique::find($anneeId)->libelle;
            Journal::noter('parametres', 'modification', "Montants modifiés : $promotion", $changements);
            Message::alerter(User::quiPeuvent('etudiants.voir', 'paiements.enregistrer'), "Montants modifiés : $promotion",
                "Les soldes des étudiants sont déjà recalculés.\n".implode("\n", array_map(
                    fn ($c) => "{$c['champ']} : ".($c['avant'] ? "{$c['avant']} avant, " : '')."{$c['apres']} maintenant", $changements)));
        }

        Etudiant::whereHas('inscriptions', fn ($q) => $q
            ->where('annee_academique_id', $anneeId)->where('promotion_id', $promotionId))
            ->lockForUpdate()->get()->each(fn ($e) => $this->recalculer($e));
    }

    public function solde(Etudiant $etudiant): array
    {
        $valides = $etudiant->paiements()->whereNull('annule_le');
        $ids = (clone $valides)->pluck('id');
        $reparti = 0;
        $annees = [];

        foreach ($this->inscriptions($etudiant) as $i) {
            $postes = [];
            foreach ($this->postes($i) as $type => $du) {
                $paye = (float) Repartition::whereIn('paiement_id', $ids)
                    ->where('inscription_id', $i->id)->where('type', $type)->sum('montant');
                $reparti += $paye;
                $postes[] = ['type' => $type, 'du' => $du / 100, 'paye' => $paye,
                    'reste' => round($du / 100 - $paye, 2)];
            }
            $annees[] = [
                'annee' => $i->annee->libelle,
                'promotion' => $i->promotion->code,
                'postes' => $postes,
                'reste_total' => round(array_sum(array_column($postes, 'reste')), 2),
                'carte_imprimable' => $postes[0]['du'] > 0 && $postes[0]['reste'] <= 0,
            ];
        }

        return ['annees' => $annees, 'excedent' => round((float) $valides->sum('montant') - $reparti, 2)];
    }
}
