<?php

use App\Http\Controllers\Api\{AdminController, AuthController, BordereauController, CarteController, EtudiantController, PaiementController, PromotionController, UtilisateurController};
use App\Http\Middleware\Admin;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');

// Page publique ouverte par le QR code de la carte
Route::post('cartes/{jeton}', [CarteController::class, 'consulter'])->whereUuid('jeton')->middleware('throttle:30,1,cartes');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('referentiels', [AdminController::class, 'referentiels']);

    Route::apiResource('etudiants', EtudiantController::class)->except('destroy');
    Route::post('etudiants/{etudiant}/inscriptions', [EtudiantController::class, 'inscrire']);
    Route::post('etudiants/{etudiant}/photo', [CarteController::class, 'photo']);
    Route::post('etudiants/{etudiant}/carte', [CarteController::class, 'store']);
    Route::post('etudiants/{etudiant}/pin', [CarteController::class, 'pin']);
    Route::get('etudiants/{etudiant}/carte.pdf', [CarteController::class, 'pdf']);
    Route::post('bordereaux/lire', [BordereauController::class, 'lire']);
    Route::get('paiements/{paiement}/image', [BordereauController::class, 'image']);
    Route::post('paiements', [PaiementController::class, 'store']);

    Route::middleware(Admin::class)->group(function () {
        Route::post('annees', [AdminController::class, 'creerAnnee']);
        Route::put('annees/{annee}/activer', [AdminController::class, 'activerAnnee']);
        Route::apiResource('promotions', PromotionController::class)->except('show');
        Route::apiResource('utilisateurs', UtilisateurController::class)->only('index', 'store', 'update');
        Route::put('frais/{frais}', [AdminController::class, 'modifierFrais']);
        Route::post('paiements/{paiement}/annuler', [PaiementController::class, 'annuler']);
    });
});
