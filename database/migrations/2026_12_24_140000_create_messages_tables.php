<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('auteur');
            $t->boolean('alerte')->default(false); // vrai : écrite par l'application elle-même
            $t->boolean('important')->default(false);
            $t->string('destinataires');           // « Toute l'équipe », « Rôle Agent » ou un nom
            $t->string('titre', 120);
            $t->text('contenu');
            $t->string('lien')->nullable();        // page de l'application à ouvrir
            $t->timestamp('created_at')->index();
        });

        Schema::create('message_user', function (Blueprint $t) {
            $t->foreignId('message_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('lu_le')->nullable();
            $t->timestamp('supprime_le')->nullable(); // supprimé de la boîte de cette personne seulement
            $t->primary(['user_id', 'message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_user');
        Schema::dropIfExists('messages');
    }
};
