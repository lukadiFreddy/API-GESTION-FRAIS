<?php

use App\Http\Controllers\Api\{AdminController, AnneeController, AuthController, BordereauController, CarteController, EtudiantController, FraisController, JournalController, MessageController, OtpController, PaiementController, ProfilController, PromotionController, ReleveController, RoleController, TableauDeBordController, UtilisateurController};
use App\Http\Middleware\{Otp, Permission};
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');

// Page publique ouverte par le QR code de la carte
Route::post('cartes/{jeton}', [CarteController::class, 'consulter'])->whereUuid('jeton')->middleware('throttle:30,1,cartes');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);

    // Mon compte
    Route::get('profil', [ProfilController::class, 'show']);
    Route::put('profil', [ProfilController::class, 'update'])->middleware('throttle:10,1,profil');
    Route::put('profil/mot-de-passe', [ProfilController::class, 'motDePasse'])->middleware('throttle:10,1,profil');
    Route::get('profil/photo', [ProfilController::class, 'voirPhoto']);
    Route::post('profil/photo', [ProfilController::class, 'photo']);

    // Alertes et messages : ouverts à tous les rôles
    Route::get('messages', [MessageController::class, 'index']);
    Route::get('messages/resume', [MessageController::class, 'resume']);
    Route::get('messages/destinataires', [MessageController::class, 'destinataires']);
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:20,1,messages');
    Route::put('messages/lus', [MessageController::class, 'toutLire']);
    Route::put('messages/{message}/lu', [MessageController::class, 'lire'])->whereNumber('message');
    Route::delete('messages/{message}', [MessageController::class, 'destroy'])->whereNumber('message');

    Route::get('referentiels', [AdminController::class, 'referentiels']);

    // Permission::class.':a,b' laisse passer si le rôle a la permission a ou b (liste dans App\Models\Role)
    Route::middleware(Permission::class.':etudiants.voir')
        ->get('tableau-de-bord/etudiants', [TableauDeBordController::class, 'etudiants']);
    // Chercher un étudiant sert aussi à enregistrer un paiement ou à délivrer une carte
    Route::middleware(Permission::class.':etudiants.voir,paiements.enregistrer,cartes.delivrer')->group(function () {
        Route::apiResource('etudiants', EtudiantController::class)->only('index', 'show');
        Route::get('etudiants/{etudiant}/photo', [CarteController::class, 'voirPhoto']);
    });
    Route::middleware(Permission::class.':etudiants.gerer')->group(function () {
        Route::apiResource('etudiants', EtudiantController::class)->only('store', 'update');
        Route::post('etudiants/{etudiant}/inscriptions', [EtudiantController::class, 'inscrire']);
    });

    Route::middleware(Permission::class.':paiements.voir')->group(function () {
        Route::get('tableau-de-bord/paiements', [TableauDeBordController::class, 'paiements']);
        Route::get('paiements', [PaiementController::class, 'index']);
        Route::get('paiements/{paiement}/image', [BordereauController::class, 'image']);
    });
    Route::middleware(Permission::class.':paiements.enregistrer')->group(function () {
        Route::post('bordereaux/lire', [BordereauController::class, 'lire']);
        Route::post('paiements', [PaiementController::class, 'store']);
    });
    Route::middleware(Permission::class.':paiements.annuler')
        ->post('paiements/{paiement}/annuler', [PaiementController::class, 'annuler']);
    Route::middleware([Permission::class.':paiements.verifier', 'throttle:20,1,releve'])
        ->post('releves/verifier', [ReleveController::class, 'verifier']);

    Route::middleware(Permission::class.':cartes.voir')
        ->get('tableau-de-bord/cartes', [TableauDeBordController::class, 'cartes']);
    Route::middleware(Permission::class.':cartes.delivrer')->group(function () {
        Route::post('etudiants/{etudiant}/photo', [CarteController::class, 'photo']);
        Route::post('etudiants/{etudiant}/carte', [CarteController::class, 'store']);
        Route::post('etudiants/{etudiant}/pin', [CarteController::class, 'pin']);
        Route::get('etudiants/{etudiant}/carte.pdf', [CarteController::class, 'pdf']);
    });

    Route::middleware(Permission::class.':historique.voir')->get('journal', [JournalController::class, 'index']);

    Route::middleware(Permission::class.':parametres.gerer,utilisateurs.gerer')->group(function () {
        Route::get('otp', [OtpController::class, 'etat']);
        Route::post('otp/preparer', [OtpController::class, 'preparer'])->middleware('throttle:5,1,otp-preparer');
        Route::post('otp/verifier', [OtpController::class, 'verifier'])->middleware('throttle:5,1,otp-verifier');
        Route::post('otp/fermer', [OtpController::class, 'fermer']);
        Route::delete('otp', [OtpController::class, 'changer'])->middleware([Otp::class, 'throttle:5,1,otp-changer']);
        Route::get('tableau-de-bord/parametres', [TableauDeBordController::class, 'parametres'])->middleware(Otp::class);
    });

    // Module Paramètres : le code du téléphone est exigé
    Route::middleware([Permission::class.':parametres.gerer', Otp::class])->group(function () {
        Route::apiResource('annees', AnneeController::class)->except('show');
        Route::put('annees/{annee}/activer', [AnneeController::class, 'activer']);
        Route::get('annees/{annee}/frais', [FraisController::class, 'index']);
        Route::put('annees/{annee}/frais/{promotion}', [FraisController::class, 'update']);
        Route::apiResource('promotions', PromotionController::class)->except('show');
    });
    Route::middleware([Permission::class.':utilisateurs.gerer', Otp::class])->group(function () {
        Route::apiResource('utilisateurs', UtilisateurController::class)->except('show');
        Route::delete('utilisateurs/{utilisateur}/otp', [UtilisateurController::class, 'reinitialiserOtp']);
        Route::apiResource('roles', RoleController::class)->except('show');
    });
});
