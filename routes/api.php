<?php

use App\Http\Controllers\Api\{AdminController, AnneeController, AuthController, BordereauController, CarteController, EtudiantController, FraisController, OtpController, PaiementController, ProfilController, PromotionController, TableauDeBordController, UtilisateurController};
use App\Http\Middleware\{Admin, Otp};
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');

// Page publique ouverte par le QR code de la carte
Route::post('cartes/{jeton}', [CarteController::class, 'consulter'])->whereUuid('jeton')->middleware('throttle:30,1,cartes');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);

    // Mon compte
    Route::put('profil', [ProfilController::class, 'update'])->middleware('throttle:10,1,profil');
    Route::put('profil/mot-de-passe', [ProfilController::class, 'motDePasse'])->middleware('throttle:10,1,profil');
    Route::get('profil/photo', [ProfilController::class, 'voirPhoto']);
    Route::post('profil/photo', [ProfilController::class, 'photo']);

    Route::get('referentiels', [AdminController::class, 'referentiels']);
    Route::get('tableau-de-bord/etudiants', [TableauDeBordController::class, 'etudiants']);
    Route::get('tableau-de-bord/paiements', [TableauDeBordController::class, 'paiements']);
    Route::get('tableau-de-bord/cartes', [TableauDeBordController::class, 'cartes']);

    Route::apiResource('etudiants', EtudiantController::class)->except('destroy');
    Route::post('etudiants/{etudiant}/inscriptions', [EtudiantController::class, 'inscrire']);
    Route::get('etudiants/{etudiant}/photo', [CarteController::class, 'voirPhoto']);
    Route::post('etudiants/{etudiant}/photo', [CarteController::class, 'photo']);
    Route::post('etudiants/{etudiant}/carte', [CarteController::class, 'store']);
    Route::post('etudiants/{etudiant}/pin', [CarteController::class, 'pin']);
    Route::get('etudiants/{etudiant}/carte.pdf', [CarteController::class, 'pdf']);
    Route::post('bordereaux/lire', [BordereauController::class, 'lire']);
    Route::get('paiements/{paiement}/image', [BordereauController::class, 'image']);
    Route::get('paiements', [PaiementController::class, 'index']);
    Route::post('paiements', [PaiementController::class, 'store']);

    Route::middleware(Admin::class)->group(function () {
        Route::post('paiements/{paiement}/annuler', [PaiementController::class, 'annuler']);

        Route::get('otp', [OtpController::class, 'etat']);
        Route::post('otp/preparer', [OtpController::class, 'preparer'])->middleware('throttle:5,1,otp-preparer');
        Route::post('otp/verifier', [OtpController::class, 'verifier'])->middleware('throttle:5,1,otp-verifier');

        // Module Paramètres : le code du téléphone est exigé
        Route::middleware(Otp::class)->group(function () {
            Route::apiResource('annees', AnneeController::class)->except('show');
            Route::put('annees/{annee}/activer', [AnneeController::class, 'activer']);
            Route::get('annees/{annee}/frais', [FraisController::class, 'index']);
            Route::put('annees/{annee}/frais/{promotion}', [FraisController::class, 'update']);
            Route::apiResource('promotions', PromotionController::class)->except('show');
            Route::apiResource('utilisateurs', UtilisateurController::class)->only('index', 'store', 'update');
        });
    });
});
