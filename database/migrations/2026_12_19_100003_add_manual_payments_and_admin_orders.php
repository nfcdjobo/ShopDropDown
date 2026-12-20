<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des paiements tenu par l'administration :
 *  - paiements encaissés hors plateforme (espèces, mobile money direct, virement…) ;
 *  - annulation tracée d'un enregistrement erroné (jamais de suppression) ;
 *  - commandes saisies par un administrateur (WhatsApp, téléphone, boutique), sans compte client obligatoire.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Commandes ───────────────────────────────────────────────────
        DB::statement('ALTER TABLE orders ALTER COLUMN user_id DROP NOT NULL');
        DB::statement('ALTER TABLE orders ALTER COLUMN shipping_email DROP NOT NULL'); // client WhatsApp sans e-mail

        Schema::table('orders', function (Blueprint $table) {
            $table->string('source', 20)->default('web');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index('source');
        });
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_source_check CHECK (source IN ('web', 'whatsapp', 'phone', 'store', 'other'))");

        // ── Paiements ───────────────────────────────────────────────────
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->uuid('idempotency_key')->nullable()->unique();   // un double clic n'enregistre pas deux fois
            $table->timestamp('voided_at')->nullable();
            $table->foreignUuid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->index(['provider', 'status', 'paid_at']);
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_status_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('initiated', 'pending', 'success', 'failed', 'expired', 'voided'))");

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_purpose_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_purpose_check CHECK (purpose IN ('full', 'deposit', 'balance', 'partial'))");

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_provider_check CHECK (provider IN ('cinetpay', 'manual'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)');
        // Un paiement manuel indique toujours qui l'a saisi
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_manual_recorded_by_check CHECK (provider <> 'manual' OR recorded_by IS NOT NULL OR status = 'voided')");

        // Une seule transaction mobile money / un seul reçu pour un même moyen : pas d'encaissement en double
        DB::statement("CREATE UNIQUE INDEX payments_manual_external_ref ON payments (method, lower(provider_transaction_id)) WHERE provider = 'manual' AND status = 'success' AND provider_transaction_id IS NOT NULL");

        // Un seul paiement en ligne réussi comptabilisé par commande (les paiements manuels s'ajoutent à côté)
        DB::statement('DROP INDEX IF EXISTS payments_one_success_per_order');
        DB::statement("CREATE UNIQUE INDEX payments_one_success_per_order ON payments (order_id) WHERE provider = 'cinetpay' AND status = 'success' AND is_duplicate = false");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS payments_one_success_per_order');
        DB::statement('DROP INDEX IF EXISTS payments_manual_external_ref');

        // Les paiements manuels n'existaient pas : on ne peut pas les garder sans perdre leur sens
        DB::table('payments')->where('provider', 'manual')->delete();

        DB::statement("CREATE UNIQUE INDEX payments_one_success_per_order ON payments (order_id) WHERE status = 'success' AND is_duplicate = false");

        foreach (['payments_manual_recorded_by_check', 'payments_amount_check', 'payments_provider_check', 'payments_purpose_check', 'payments_status_check'] as $constraint) {
            DB::statement("ALTER TABLE payments DROP CONSTRAINT IF EXISTS {$constraint}");
        }
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('initiated', 'pending', 'success', 'failed', 'expired'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_purpose_check CHECK (purpose IN ('full', 'deposit'))");

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['provider', 'status', 'paid_at']);
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['note', 'idempotency_key', 'voided_at', 'void_reason']);
        });

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_source_check');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('source');
        });

        // Ne repasse en NOT NULL que si aucune commande sans compte n'existe (sinon l'erreur protège les données)
        DB::statement("UPDATE orders SET shipping_email = '' WHERE shipping_email IS NULL");
        DB::statement('ALTER TABLE orders ALTER COLUMN shipping_email SET NOT NULL');
        DB::statement('ALTER TABLE orders ALTER COLUMN user_id SET NOT NULL');
    }
};
