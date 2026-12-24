<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

// Téléphone perdu : php artisan otp:reinitialiser email
Artisan::command('otp:reinitialiser {email}', function (string $email) {
    User::where('email', $email)->firstOrFail()
        ->oublierTelephone();
    $this->info('Le code sera à configurer de nouveau à la prochaine entrée dans Paramètres.');
})->purpose('Efface le code OTP d\'un administrateur qui a perdu son téléphone');

// Première mise en ligne : remplit une base vide, et ne touche plus à rien ensuite
Artisan::command('app:installer', function () {
    if (User::exists()) {
        $this->info('Base déjà installée.');

        return;
    }
    $this->call('db:seed', ['--force' => true]);
})->purpose('Crée le premier administrateur, l\'année et les promotions si la base est vide');
