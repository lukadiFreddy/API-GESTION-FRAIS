<?php

use App\Http\Controllers\Api\{AdminController, AuthController, BordereauController, CarteController, EtudiantController, OtpController, PaiementController, PromotionController, TableauDeBordController, UtilisateurController};
use App\Http\Middleware\{Admin, Otp};
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');

// Page publique ouverte par le QR code de la carte
Route::post('cartes/{jeton}', [CarteController::class, 'consulter'])->whereUuid('jeton')->middleware('throttle:30,1,cartes');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('referentiels', [AdminController::class, 'referentiels']);
    Route::get('tableau-de-bord/etudiants', [TableauDeBordController::class, 'etudiants']);
    Route::get('tableau-de-bord/paiements', [TableauDeBordController::class, 'paiements']);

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
            Route::post('annees', [AdminController::class, 'creerAnnee']);
            Route::put('annees/{annee}/activer', [AdminController::class, 'activerAnnee']);
            Route::apiResource('promotions', PromotionController::class)->except('show');
            Route::apiResource('utilisateurs', UtilisateurController::class)->only('index', 'store', 'update');
            Route::put('frais/{frais}', [AdminController::class, 'modifierFrais']);
        });
    });
});
