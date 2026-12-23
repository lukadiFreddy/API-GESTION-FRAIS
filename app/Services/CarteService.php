<?php
namespace App\Services;

use App\Models\{Carte, Etudiant, Inscription};
use chillerlan\QRCode\{QRCode, QROptions};
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use Dompdf\{Dompdf, Options};
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Support\Str;

class CarteService
{
    private const MM = 72 / 25.4; // 1 mm en points PDF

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

    public function pdf(Etudiant $etudiant): string
    {
        $inscription = $this->inscriptionPayee($etudiant);
        $carte = $etudiant->cartes()->where('active', true)->first();
        abort_if(! $carte, 422, "Cet étudiant n'a pas encore de carte.");

        $photo = $etudiant->photo ? Storage::disk('local')->get($etudiant->photo) : null;

        $pdf = new Dompdf(new Options([
            'defaultFont' => 'Helvetica',
            'isRemoteEnabled' => false,
            'fontCache' => sys_get_temp_dir(),
            'tempDir' => sys_get_temp_dir(),
        ]));
        $pdf->setPaper([0, 0, 85.6 * self::MM, 54 * self::MM]);
        $pdf->loadHtml(view('pdf.carte', [
            'etudiant' => $etudiant,
            'inscription' => $inscription,
            'logo' => $this->jpeg(file_get_contents(resource_path('images/logo-isipa.jpg'))),
            'photo' => $photo ? $this->jpeg($photo) : null,
            'qr' => $this->qr(config('gestion.front_url').'/carte/'.$carte->jeton),
        ])->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    private function jpeg(string $contenu): string
    {
        return 'data:image/jpeg;base64,'.base64_encode($contenu);
    }

    /** QR en SVG : net à l'impression et sans l'extension PHP gd. */
    private function qr(string $lien): string
    {
        return (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'eccLevel' => EccLevel::M,
            'outputBase64' => true,
            'drawLightModules' => false,
            'svgUseCssProperties' => false,
            'svgAddXmlHeader' => false,
        ])))->render($lien);
    }
}
