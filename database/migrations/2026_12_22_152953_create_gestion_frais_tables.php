<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->enum('role', ['admin', 'agent'])->default('agent');
        });

        Schema::create('annees_academiques', function (Blueprint $t) {
            $t->id();
            $t->string('libelle', 9)->unique();
            $t->boolean('active')->default(false);
            $t->timestamps();
        });

        Schema::create('promotions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->timestamps();
        });

        Schema::create('frais', function (Blueprint $t) {
            $t->id();
            $t->foreignId('annee_academique_id')->constrained('annees_academiques');
            $t->foreignId('promotion_id')->constrained('promotions');
            $t->enum('type', ['inscription', 'reinscription', 'tranche1', 'tranche2']);
            $t->decimal('montant', 10, 2);
            $t->timestamps();
            $t->unique(['annee_academique_id', 'promotion_id', 'type']);
        });

        Schema::create('etudiants', function (Blueprint $t) {
            $t->id();
            $t->string('matricule', 30)->unique();
            $t->string('nom');
            $t->string('postnom')->nullable();
            $t->string('prenom')->nullable();
            $t->enum('sexe', ['M', 'F']);
            $t->string('telephone', 20)->nullable();
            $t->string('photo')->nullable();
            $t->string('pin')->nullable(); // sera chiffré (haché)
            $t->timestamps();
        });

        Schema::create('inscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('etudiant_id')->constrained('etudiants');
            $t->foreignId('annee_academique_id')->constrained('annees_academiques');
            $t->foreignId('promotion_id')->constrained('promotions');
            $t->enum('statut', ['nouveau', 'ancien']);
            $t->timestamps();
            $t->unique(['etudiant_id', 'annee_academique_id']);
        });

        Schema::create('paiements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('etudiant_id')->constrained('etudiants');
            $t->foreignId('user_id')->constrained('users');
            $t->string('numero_bordereau', 30);
            $t->decimal('montant', 10, 2);
            $t->date('date_operation');
            $t->date('date_valeur')->nullable();
            $t->string('motif')->nullable();
            $t->string('remettant')->nullable();
            $t->string('image')->nullable();
            $t->dateTime('annule_le')->nullable();
            $t->foreignId('annule_par')->nullable()->constrained('users');
            $t->string('motif_annulation')->nullable();
            // Un bordereau ne sert qu'une fois, sauf si le paiement a été annulé
            $t->string('numero_actif', 30)->nullable()
              ->virtualAs('IF(annule_le IS NULL, numero_bordereau, NULL)')
              ->unique();
            $t->timestamps();
        });

        Schema::create('repartitions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('paiement_id')->constrained('paiements');
            $t->foreignId('inscription_id')->constrained('inscriptions');
            $t->enum('type', ['inscription', 'reinscription', 'tranche1', 'tranche2']);
            $t->decimal('montant', 10, 2);
            $t->timestamps();
        });

        Schema::create('cartes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('etudiant_id')->constrained('etudiants');
            $t->uuid('jeton')->unique(); // contenu dans le QR code
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['cartes', 'repartitions', 'paiements', 'inscriptions',
                  'etudiants', 'frais', 'promotions', 'annees_academiques'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
