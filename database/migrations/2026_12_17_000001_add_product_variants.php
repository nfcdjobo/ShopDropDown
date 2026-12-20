<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // null = pas de choix à faire ; sinon 'taille' ou 'pointure'
        Schema::table('products', function (Blueprint $table) {
            $table->string('variant_type', 20)->nullable();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();

            $table->string('value', 30);              // "M", "XL", "42"
            $table->string('sku')->nullable()->unique();
            $table->unsignedInteger('stock')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['product_id', 'sort_order']);
        });

        // Une valeur unique par produit, hors lignes supprimées (PostgreSQL)
        DB::statement('CREATE UNIQUE INDEX product_variants_value_unique ON product_variants (product_id, value) WHERE deleted_at IS NULL');

        // Le même produit en 41 et en 42 = deux lignes de panier
        Schema::table('cart_items', function (Blueprint $table) {
            $table->string('selection_key', 32)->default('');
            $table->dropUnique(['cart_id', 'product_id']);
            $table->unique(['cart_id', 'product_id', 'selection_key']);
        });
    }

    public function down(): void
    {
        // Échoue si un panier contient le même produit en plusieurs tailles
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique(['cart_id', 'product_id', 'selection_key']);
            $table->unique(['cart_id', 'product_id']);
            $table->dropColumn('selection_key');
        });

        Schema::dropIfExists('product_variants');

        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('variant_type'));
    }
};
