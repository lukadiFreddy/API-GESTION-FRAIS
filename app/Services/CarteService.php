<?php
namespace App\Services;

use App\Models\{Carte, Etudiant, Inscription};
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Support\Str;

class CarteService
{
    public function __construct(private PaiementService $paiements) {}

    /** Inscription de l'année active, si l'inscription ou la réinscription est entièrement payée. */
    private function inscriptionPayee(Etudiant $etudiant): Inscription
    {
        $inscription = $etudiant->inscriptions()->with('annee', 'promotion')
            ->whereHas('annee', fn ($q) => $q->where('active', true))->first();
        abort_if(! $inscription, 422, "L'étudiant n'est pas inscrit pour l'année active.");

        $annee = collect($this->paiements->solde($etudiant)['annees'])
            ->firstWhere('annee', $inscription->annee->libelle);
        abort_unless($annee['carte_imprimable'], 422,
            "Carte refusée : l'inscription ou la réinscription n'est pas entièrement payée.");

        return $inscription;
    }

    /** Crée la carte et son PIN. L'ancienne carte, s'il y en a une, ne marche plus. */
    public function creer(Etudiant $etudiant): string
    {
        return DB::transaction(function () use ($etudiant) {
            $etudiant = Etudiant::lockForUpdate()->findOrFail($etudiant->id);
            $this->inscriptionPayee($etudiant);

            $etudiant->cartes()->where('active', true)->update(['active' => false]);
            $etudiant->cartes()->create(['jeton' => (string) Str::uuid()]);

            return $this->nouveauPin($etudiant);
        });
    }

    /** Le PIN n'est lisible qu'ici : la base ne garde que sa version hachée. */
    public function nouveauPin(Etudiant $etudiant): string
    {
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $etudiant->update(['pin' => Hash::make($pin)]);

        return $pin;
    }
}
