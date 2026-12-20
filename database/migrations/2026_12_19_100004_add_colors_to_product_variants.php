<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Couleur des articles.
 *
 * Une variante devient une combinaison : taille/pointure (value) et/ou couleur (color),
 * avec son propre stock. Ex. « 42 · Noir » et « 42 · Blanc » sont deux lignes.
 * Le panier et les commandes ne changent pas : ils retiennent toujours un id de variante.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Le client doit-il choisir une couleur ? (en plus ou à la place de la taille)
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('has_colors')->default(false);
        });

        // L'ancien index unique (product_id, value) est retiré AVANT de modifier la colonne
        DB::statement('DROP INDEX IF EXISTS product_variants_value_unique');

        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('value', 30)->nullable()->change();     // null = produit sans taille (couleur seule)
            $table->string('color', 40)->nullable()->after('value'); // « Noir », « Bleu marine »
            $table->string('color_hex', 7)->nullable()->after('color'); // pastille affichée : #1F2937
        });

        // Une seule ligne par combinaison taille + couleur, hors lignes supprimées
        DB::statement(
            "CREATE UNIQUE INDEX product_variants_combo_unique ON product_variants "
            . "(product_id, COALESCE(value, ''), COALESCE(color, '')) WHERE deleted_at IS NULL"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS product_variants_combo_unique');

        // Échoue si des variantes « couleur seule » (value null) ou plusieurs couleurs d'une même taille existent
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn(['color', 'color_hex']);
            $table->string('value', 30)->nullable(false)->change();
        });

        DB::statement('CREATE UNIQUE INDEX product_variants_value_unique ON product_variants (product_id, value) WHERE deleted_at IS NULL');

        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('has_colors'));
    }
};
