<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paiement en ligne CinetPay, acompte par produit, frais de livraison par produit / zone.
 * Écrite pour PostgreSQL (contraintes CHECK et index partiels).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Produits : acompte + frais de livraison ──────────────────────
        Schema::table('products', function (Blueprint $table) {
            // Paiement en deux fois : acompte en ligne, reste à la livraison
            $table->boolean('allow_partial_payment')->default(false);
            $table->unsignedTinyInteger('partial_payment_percent')->nullable(); // 1 à 99

            // default = frais de la bannière, custom = frais propres au produit, free = aucun frais
            $table->string('shipping_mode', 10)->default('default');
            $table->unsignedInteger('shipping_fee_abidjan')->nullable();
            $table->unsignedInteger('shipping_fee_outside_abidjan')->nullable();
        });
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_shipping_mode_check CHECK (shipping_mode IN ('default', 'custom', 'free'))");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_partial_payment_percent_check CHECK (partial_payment_percent IS NULL OR (partial_payment_percent BETWEEN 1 AND 99))');

        // ── Bannière : frais d'expédition hors d'Abidjan ─────────────────
        // frais_livraison_defaut (existant) = frais dans Abidjan
        Schema::table('bannieres', function (Blueprint $table) {
            $table->integer('frais_expedition_defaut')->default(2000)->after('frais_livraison_defaut');
        });

        // ── Commandes ────────────────────────────────────────────────────
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_zone', 10)->nullable();          // abidjan | outside
            $table->string('payment_plan', 12)->default('on_delivery'); // full | deposit | on_delivery
            $table->decimal('amount_due_online', 12, 2)->default(0);  // à payer en ligne avant livraison
            $table->decimal('amount_paid', 12, 2)->default(0);        // réellement encaissé
            $table->timestamp('payment_expires_at')->nullable();      // annulation auto si non payée

            $table->index(['payment_plan', 'payment_status', 'payment_expires_at']);
        });

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_status_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_check CHECK (payment_status IN ('unpaid', 'pending', 'partially_paid', 'paid', 'failed', 'refunded'))");
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_method_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('cash_on_delivery', 'mobile_money', 'card', 'bank_transfer', 'cinetpay'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_plan_check CHECK (payment_plan IN ('full', 'deposit', 'on_delivery'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_shipping_zone_check CHECK (shipping_zone IS NULL OR shipping_zone IN ('abidjan', 'outside'))");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amount_paid_check CHECK (amount_paid >= 0)');

        // ── Lignes de commande : règles figées au moment de la commande ──
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedTinyInteger('deposit_percent')->nullable();
            $table->decimal('shipping_fee', 12, 2)->default(0);
        });

        // ── Tentatives de paiement ───────────────────────────────────────
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('provider', 20)->default('cinetpay');
            $table->string('reference', 30)->unique();              // merchant_transaction_id envoyé à CinetPay
            $table->string('purpose', 10);                          // full | deposit
            $table->unsignedInteger('amount');                      // en FCFA (entier)
            $table->string('currency', 3)->default('XOF');

            // initiated → pending → success | failed | expired
            $table->string('status', 12)->default('initiated');

            $table->string('provider_transaction_id')->nullable()->index();
            $table->string('payment_token')->nullable();
            $table->string('notify_token_hash', 64)->nullable();    // SHA-256 du notify_token (jamais en clair)
            $table->text('payment_url')->nullable();
            $table->string('provider_status', 40)->nullable();      // dernier statut brut CinetPay
            $table->string('failure_reason')->nullable();

            // Anomalies à traiter par un humain (remboursement, montant différent…)
            $table->boolean('is_duplicate')->default(false);
            $table->boolean('needs_review')->default(false);

            $table->unsignedInteger('check_count')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->json('provider_payload')->nullable();           // dernière réponse utile (sans secrets)
            $table->ipAddress('ip_address')->nullable();

            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['status', 'last_checked_at']);
        });

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('initiated', 'pending', 'success', 'failed', 'expired'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_purpose_check CHECK (purpose IN ('full', 'deposit'))");

        // Une seule tentative ouverte par commande : deux clics simultanés ne créent pas deux paiements
        DB::statement("CREATE UNIQUE INDEX payments_one_open_per_order ON payments (order_id) WHERE status IN ('initiated', 'pending')");
        // Un seul paiement réussi comptabilisé par commande (un doublon éventuel est marqué is_duplicate)
        DB::statement("CREATE UNIQUE INDEX payments_one_success_per_order ON payments (order_id) WHERE status = 'success' AND is_duplicate = false");
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['deposit_percent', 'shipping_fee']);
        });

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_amount_paid_check');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_shipping_zone_check');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_plan_check');

        // Les commandes payées en ligne repassent sur des valeurs connues de l'ancien schéma
        DB::table('orders')->where('payment_method', 'cinetpay')->update(['payment_method' => 'mobile_money']);
        DB::table('orders')->where('payment_status', 'partially_paid')->update(['payment_status' => 'pending']);

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_method_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('cash_on_delivery', 'mobile_money', 'card', 'bank_transfer'))");
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_status_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_check CHECK (payment_status IN ('unpaid', 'pending', 'paid', 'failed', 'refunded'))");

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_plan', 'payment_status', 'payment_expires_at']);
            $table->dropColumn(['shipping_zone', 'payment_plan', 'amount_due_online', 'amount_paid', 'payment_expires_at']);
        });

        Schema::table('bannieres', function (Blueprint $table) {
            $table->dropColumn('frais_expedition_defaut');
        });

        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_partial_payment_percent_check');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_shipping_mode_check');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['allow_partial_payment', 'partial_payment_percent', 'shipping_mode', 'shipping_fee_abidjan', 'shipping_fee_outside_abidjan']);
        });
    }
};
