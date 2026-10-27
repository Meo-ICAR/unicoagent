<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partita IVA dell'azienda: unicooam, interrogato col numero WhatsApp, risponde con la partita IVA della società del produttore e
 * unicoagent la confronta con questa colonna per agganciare l'azienda giusta (senza un database in comune).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('companies') && ! Schema::hasColumn('companies', 'vat_number')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->string('vat_number', 20)->nullable()->index()->after('name')->comment('Partita IVA: aggancia l\'azienda al produttore restituito da unicooam');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('companies', 'vat_number')) {
            Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('vat_number'));
        }
    }
};
