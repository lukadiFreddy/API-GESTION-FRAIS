<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('otp_secret')->nullable();             // chiffré
            $table->boolean('otp_actif')->default(false);       // vrai après le premier code accepté
            $table->unsignedBigInteger('otp_dernier')->default(0); // un code ne sert qu'une fois
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['otp_secret', 'otp_actif', 'otp_dernier']);
        });
    }
};
