<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('nom', 50)->unique();
            $t->string('description')->nullable();
            $t->json('permissions');
            $t->boolean('actif')->default(true);        // faux : plus proposé pour un compte
            $t->boolean('acces_total')->default(false); // Administrateur : toutes les permissions
            $t->timestamps();
        });

        $voir = ['etudiants.voir', 'paiements.voir', 'cartes.voir'];
        $roles = [
            ['Standard', 'Consulte sans rien modifier', $voir, false],
            ['Agent', 'Inscrit les étudiants, enregistre les paiements et délivre les cartes',
                ['etudiants.voir', 'etudiants.gerer', 'paiements.voir', 'paiements.enregistrer', 'cartes.voir', 'cartes.delivrer'], false],
            ['Comptable', 'Enregistre et annule les paiements',
                ['etudiants.voir', 'paiements.voir', 'paiements.enregistrer', 'paiements.annuler'], false],
            ['Administrateur', 'Peut tout faire', [], true],
        ];
        foreach ($roles as [$nom, $description, $permissions, $total]) {
            DB::table('roles')->insert(['nom' => $nom, 'description' => $description,
                'permissions' => json_encode($permissions), 'acces_total' => $total,
                'created_at' => now(), 'updated_at' => now()]);
        }

        // Les comptes existants gardent les mêmes droits qu'avant
        Schema::table('users', fn (Blueprint $t) => $t->foreignId('role_id')->nullable()->after('password')->constrained('roles'));
        foreach (['admin' => 'Administrateur', 'agent' => 'Agent'] as $ancien => $nom) {
            DB::table('users')->where('role', $ancien)
                ->update(['role_id' => DB::table('roles')->where('nom', $nom)->value('id')]);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id')->nullable(false)->change();
            $t->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->enum('role', ['admin', 'agent'])->default('agent'));
        DB::table('users')->whereIn('role_id', DB::table('roles')->where('acces_total', true)->pluck('id'))
            ->update(['role' => 'admin']);
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('role_id'));
        Schema::dropIfExists('roles');
    }
};
