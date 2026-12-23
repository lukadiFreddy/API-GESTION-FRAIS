<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

// Téléphone perdu : php artisan otp:reinitialiser email
Artisan::command('otp:reinitialiser {email}', function (string $email) {
    User::where('email', $email)->firstOrFail()
        ->forceFill(['otp_secret' => null, 'otp_actif' => false, 'otp_dernier' => 0])->save();
    $this->info('Le code sera à configurer de nouveau à la prochaine entrée dans Paramètres.');
})->purpose('Efface le code OTP d\'un administrateur qui a perdu son téléphone');
