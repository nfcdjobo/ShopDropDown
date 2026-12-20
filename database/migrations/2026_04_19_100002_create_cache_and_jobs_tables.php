<?php
// 2026_04_19_100002_create_cache_and_jobs_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fonction UUID v4 maison (pgcrypto indisponible sur ce serveur)
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_uuid_v4() RETURNS uuid AS $$
            DECLARE
                b bytea;
            BEGIN
                b := decode(md5(random()::text || clock_timestamp()::text), 'hex');
                b := set_byte(b, 6, (get_byte(b, 6) & 15) | 64);
                b := set_byte(b, 8, (get_byte(b, 8) & 63) | 128);
                RETURN encode(b, 'hex')::uuid;
            END;
            $$ LANGUAGE plpgsql VOLATILE;
        SQL);


        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });

        Schema::create('jobs', function (Blueprint $table) {
            $table->uuid('id')
                ->primary()
                ->default(DB::raw('app_uuid_v4()')); // défaut indispensable ici

            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('job_batches', function (Blueprint $table) {
            $table->uuid('id')->primary(); // Laravel remplit côté PHP
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary(); // Laravel remplit côté PHP
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');

        DB::statement('DROP FUNCTION IF EXISTS app_uuid_v4()');
    }
};
