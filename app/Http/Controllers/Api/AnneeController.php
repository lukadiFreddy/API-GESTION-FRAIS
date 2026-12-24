<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{AnneeAcademique, Frais, Journal, Message, Repartition, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AnneeController extends Controller
{
    /** Les années, la plus récente en premier, avec leurs étudiants et l'argent reçu. */
    public function index()
    {
        $recus = Repartition::join('inscriptions', 'inscriptions.id', '=', 'repartitions.inscription_id')
            ->groupBy('annee_academique_id')
            ->selectRaw('annee_academique_id, sum(repartitions.montant) as recu')
            ->pluck('recu', 'annee_academique_id');

        return AnneeAcademique::withCount('inscriptions')->orderByDesc('libelle')->get()
            ->each(fn ($a) => $a->recu = (float) ($recus[$a->id] ?? 0));
    }

    /** Crée une année avec les montants de l'année précédente, modifiables ensuite. */
    public function store(Request $r)
    {
        $d = $this->valider($r);

        $annee = DB::transaction(function () use ($d) {
            $modele = AnneeAcademique::where('libelle', '<', $d['libelle'])->orderByDesc('libelle')->first()
                ?? AnneeAcademique::orderBy('libelle')->first();
            $annee = AnneeAcademique::create($d);
            foreach (Frais::where('annee_academique_id', $modele?->id)->get() as $f) {
                Frais::create(['annee_academique_id' => $annee->id, 'promotion_id' => $f->promotion_id,
                    'type' => $f->type, 'montant' => $f->montant]);
            }
            Journal::noter('parametres', 'ajout', "Année créée : $annee->libelle");
            return $annee;
        });

        return response()->json($annee->refresh(), 201);
    }

    /** Corrige une année mal écrite. L'ordre des années décide où va l'argent : on n'y touche plus après une inscription. */
    public function update(Request $r, AnneeAcademique $annee)
    {
        $d = $this->valider($r, $annee);

        DB::transaction(function () use ($d, $annee) {
            $this->verifierVide($annee, 'elle ne peut plus être modifiée.');
            $avant = $annee->libelle;
            $annee->update($d);
            Journal::noter('parametres', 'modification', "Année modifiée : $annee->libelle",
                Journal::comparer(['a' => $avant], ['a' => $annee->libelle], ['a' => 'Année']));
        });

        return $annee;
    }

    /** Les nouveaux étudiants sont inscrits dans l'année active : il n'y en a qu'une à la fois. */
    public function activer(AnneeAcademique $annee)
    {
        DB::transaction(function () use ($annee) {
            AnneeAcademique::whereKeyNot($annee->id)->update(['active' => false]);
            $annee->update(['active' => true]);
            Journal::noter('parametres', 'modification', "Année activée : $annee->libelle");
            Message::alerter(User::where('actif', true)->get(), "Nouvelle année active : $annee->libelle",
                "Les inscriptions et les tableaux de bord utilisent maintenant l’année $annee->libelle.");
        });

        return $annee;
    }

    public function destroy(AnneeAcademique $annee)
    {
        DB::transaction(function () use ($annee) {
            $this->verifierVide($annee, 'elle ne peut pas être supprimée.');
            abort_if($annee->refresh()->active, 422, 'C’est l’année active : activez une autre année avant de la supprimer.');
            Frais::where('annee_academique_id', $annee->id)->delete();
            $annee->delete();
            Journal::noter('parametres', 'suppression', "Année supprimée : $annee->libelle");
        });

        return response()->noContent();
    }

    private function verifierVide(AnneeAcademique $annee, string $suite): void
    {
        AnneeAcademique::lockForUpdate()->findOrFail($annee->id);
        abort_if($annee->inscriptions()->exists(), 422, "Des étudiants sont inscrits dans cette année : $suite");
    }

    private function valider(Request $r, ?AnneeAcademique $annee = null): array
    {
        return $r->validate([
            'libelle' => ['bail', 'required', 'regex:/^20\d{2}-20\d{2}$/',
                Rule::unique('annees_academiques')->ignore($annee),
                function ($champ, $valeur, $echec) {
                    [$debut, $fin] = explode('-', $valeur);
                    if ((int) $fin !== $debut + 1) {
                        $echec('Une année académique dure un an, par exemple 2027-2028.');
                    }
                }],
        ], [
            'libelle.unique' => 'Cette année existe déjà.',
            'libelle.required' => 'Écrivez l’année sous la forme 2027-2028.',
            'libelle.regex' => 'Écrivez l’année sous la forme 2027-2028.',
        ]);
    }
}
