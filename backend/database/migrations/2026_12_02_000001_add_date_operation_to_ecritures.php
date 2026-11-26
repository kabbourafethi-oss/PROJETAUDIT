<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Date opération » de l'écran de saisie Kompta : date de l'opération (facture, règlement…),
 * distincte de la date comptable (mois + jour) qui porte l'écriture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecritures', function (Blueprint $table) {
            $table->date('date_operation')->nullable()->after('date');
        });
    }

    public function down(): void
    {
        Schema::table('ecritures', function (Blueprint $table) {
            $table->dropColumn('date_operation');
        });
    }
};
