<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Otp;
use App\Models\{Journal, User};
use chillerlan\QRCode\{QRCode, QROptions};
use chillerlan\QRCode\Output\QRMarkupSVG;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

class OtpController extends Controller
{
    public function etat(Request $r)
    {
        return ['actif' => $r->user()->otp_actif, 'ouvert' => Otp::ouvert($r)];
    }

    /** Première utilisation : donne le QR code à scanner avec le téléphone. */
    public function preparer(Request $r, Google2FA $otp)
    {
        $r->validate(['password' => 'required|current_password:sanctum'],
            ['password.current_password' => 'Mot de passe incorrect.']);
        abort_if($r->user()->otp_actif, 422, 'Le code est déjà configuré sur un téléphone.');

        $secret = $otp->generateSecretKey(32);
        $r->user()->forceFill(['otp_secret' => $secret])->save();
        $lien = $otp->getQRCodeUrl('GESTION-FRAIS', $r->user()->email, $secret);

        return ['secret' => $secret, 'qr' => (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => true,
            'svgUseCssProperties' => false,
        ])))->render($lien)];
    }

    public function verifier(Request $r, Google2FA $otp)
    {
        $d = $r->validate(['code' => 'required|digits:6'], ['code.*' => 'Le code contient 6 chiffres.']);

        DB::transaction(function () use ($d, $otp, $r) {
            $user = User::lockForUpdate()->findOrFail($r->user()->id);
            // Accepte aussi le code juste avant et juste après, si l'heure du téléphone est un peu décalée
            $moment = $user->otp_secret
                ? $otp->verifyKeyNewer($user->otp_secret, $d['code'], $user->otp_dernier, 1) : false;
            abort_unless($moment, 422, 'Code incorrect ou déjà utilisé. Attendez le code suivant.');
            $premier = ! $user->otp_actif;
            $user->forceFill(['otp_actif' => true, 'otp_dernier' => $moment])->save();
            Journal::noter('connexions', 'connexion',
                $premier ? 'Téléphone configuré pour le code OTP' : 'Paramètres ouverts avec le code OTP');
        });
        Otp::ouvrir($r);

        return ['actif' => true, 'ouvert' => true];
    }

    /** Referme Paramètres tout de suite, par exemple avant de quitter son poste. */
    public function fermer(Request $r)
    {
        Otp::fermer($r->user()->currentAccessToken()->getKey());

        return response()->noContent();
    }

    /** Changer de téléphone : l'ancien code ne marche plus, un nouveau QR code sera demandé. */
    public function changer(Request $r)
    {
        $r->validate(['password' => 'required|current_password:sanctum'],
            ['password.*' => 'Mot de passe incorrect.']);
        $r->user()->oublierTelephone();
        Journal::noter('comptes', 'modification', 'Changement de téléphone pour le code OTP');

        return response()->noContent();
    }
}
