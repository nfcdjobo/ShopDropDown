<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rattache les pages vues et les actions des visiteurs à un produit,
 * pour les statistiques par produit (plus vus, plus cliqués, ajoutés au panier…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitor_page_views', function (Blueprint $table) {
            $table->foreignUuid('product_id')->nullable()->after('route_name')->constrained('products')->nullOnDelete();
            $table->string('search_term', 100)->nullable()->after('query'); // recherche tapée dans la boutique
            $table->index(['product_id', 'created_at']);
        });

        Schema::table('visitor_events', function (Blueprint $table) {
            $table->foreignUuid('product_id')->nullable()->after('visitor_device_id')->constrained('products')->nullOnDelete();
            $table->index(['product_id', 'type', 'occurred_at']);

            // Millisecondes : garde l'ordre exact des actions faites dans la même seconde
            $table->timestamp('occurred_at', 3)->change();
        });
    }

    public function down(): void
    {
        Schema::table('visitor_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });

        Schema::table('visitor_page_views', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn('search_term');
        });
    }
};
