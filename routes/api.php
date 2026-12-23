<?php

use App\Http\Controllers\Api\{AdminController, AuthController, EtudiantController, PaiementController, UtilisateurController};
use App\Http\Middleware\Admin;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('referentiels', [AdminController::class, 'referentiels']);

    Route::apiResource('etudiants', EtudiantController::class)->except('destroy');
    Route::post('etudiants/{etudiant}/inscriptions', [EtudiantController::class, 'inscrire']);
    Route::post('paiements', [PaiementController::class, 'store']);

    Route::middleware(Admin::class)->group(function () {
        Route::post('annees', [AdminController::class, 'creerAnnee']);
        Route::put('annees/{annee}/activer', [AdminController::class, 'activerAnnee']);
        Route::apiResource('utilisateurs', UtilisateurController::class)->only('index', 'store', 'update');
        Route::put('frais/{frais}', [AdminController::class, 'modifierFrais']);
        Route::post('paiements/{paiement}/annuler', [PaiementController::class, 'annuler']);
    });
});
