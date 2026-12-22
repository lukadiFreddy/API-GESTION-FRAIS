<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('users')->updateOrInsert(
            ['email' => 'admin@gestion-frais.test'],
            ['name' => 'Administrateur', 'password' => Hash::make('Admin@2026'), 'role' => 'admin']
        );

        DB::table('annees_academiques')->updateOrInsert(
            ['libelle' => '2026-2027'], ['active' => true]
        );
        $annee = DB::table('annees_academiques')->where('libelle', '2026-2027')->value('id');

        foreach (['LGL1', 'LGL2', 'LGL3', 'MGL1', 'MGL2'] as $code) {
            DB::table('promotions')->updateOrInsert(['code' => $code]);
            $promo = DB::table('promotions')->where('code', $code)->value('id');
            $tranche = str_starts_with($code, 'LGL') ? 340 : 390;

            $montants = [
                'inscription' => 40, 'reinscription' => 90,
                'tranche1' => $tranche, 'tranche2' => $tranche,
            ];

            foreach ($montants as $type => $montant) {
                DB::table('frais')->updateOrInsert(
                    ['annee_academique_id' => $annee, 'promotion_id' => $promo, 'type' => $type],
                    ['montant' => $montant]
                );
            }
        }
    }
}
