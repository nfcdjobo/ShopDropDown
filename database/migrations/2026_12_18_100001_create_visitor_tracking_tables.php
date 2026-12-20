<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi des visiteurs :
 *  - visitor_devices    : un appareil (navigateur) identifié par un cookie
 *  - visitor_sessions   : une visite (se termine après 30 min sans activité)
 *  - visitor_page_views : chaque page affichée
 *  - visitor_events     : chaque action (clic, saisie, défilement, envoi de formulaire, requête…)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('visitor_key', 64)->unique();      // valeur du cookie
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->text('user_agent')->nullable();
            $table->string('device_type', 20)->default('desktop'); // mobile, tablet, desktop, tv, bot
            $table->string('device_brand', 60)->nullable();
            $table->string('device_model', 120)->nullable();
            $table->string('os_name', 40)->nullable();
            $table->string('os_version', 40)->nullable();
            $table->string('browser_name', 40)->nullable();
            $table->string('browser_version', 40)->nullable();
            $table->boolean('is_bot')->default(false);

            // Renseigné par le navigateur
            $table->string('language', 35)->nullable();
            $table->string('languages', 255)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->unsignedSmallInteger('screen_width')->nullable();
            $table->unsignedSmallInteger('screen_height')->nullable();
            $table->decimal('pixel_ratio', 4, 2)->nullable();
            $table->unsignedSmallInteger('color_depth')->nullable();
            $table->boolean('touch')->nullable();
            $table->decimal('memory_gb', 5, 2)->nullable();
            $table->unsignedSmallInteger('cpu_cores')->nullable();
            $table->string('connection_type', 20)->nullable();
            $table->string('platform', 60)->nullable();
            $table->boolean('is_pwa')->nullable();
            $table->jsonb('client_info')->nullable();          // reste des infos navigateur

            $table->string('first_ip', 45)->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->string('country', 2)->nullable();

            $table->unsignedInteger('visits_count')->default(0);
            $table->unsignedInteger('page_views_count')->default(0);
            $table->unsignedInteger('events_count')->default(0);

            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();

            $table->index(['device_type', 'last_seen_at']);
        });

        Schema::create('visitor_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('visitor_device_id')->constrained('visitor_devices')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('ip', 45)->nullable();
            $table->string('landing_path', 2048)->nullable();
            $table->string('referrer', 2048)->nullable();
            $table->string('referrer_host', 255)->nullable();
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 120)->nullable();
            $table->string('utm_term', 120)->nullable();
            $table->string('utm_content', 120)->nullable();

            $table->unsignedInteger('page_views_count')->default(0);
            $table->unsignedInteger('events_count')->default(0);

            $table->timestamp('started_at')->index();
            $table->timestamp('last_activity_at')->index();
            $table->timestamps();

            $table->index(['visitor_device_id', 'last_activity_at']);
        });

        Schema::create('visitor_page_views', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('visitor_session_id')->constrained('visitor_sessions')->cascadeOnDelete();
            $table->foreignUuid('visitor_device_id')->constrained('visitor_devices')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('method', 10)->default('GET');
            $table->string('path', 2048);
            $table->string('query', 2048)->nullable();
            $table->string('route_name', 120)->nullable()->index();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('title', 255)->nullable();
            $table->string('referrer', 2048)->nullable();
            $table->unsignedInteger('server_time_ms')->nullable();

            // Mis à jour par le navigateur
            $table->unsignedInteger('load_time_ms')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedTinyInteger('max_scroll_percent')->nullable();
            $table->unsignedSmallInteger('viewport_width')->nullable();
            $table->unsignedSmallInteger('viewport_height')->nullable();
            $table->unsignedInteger('events_count')->default(0);

            $table->timestamp('created_at')->index();
            $table->timestamp('updated_at')->nullable();

            $table->index(['visitor_session_id', 'created_at']);
        });

        Schema::create('visitor_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('visitor_page_view_id')->nullable()->constrained('visitor_page_views')->cascadeOnDelete();
            $table->foreignUuid('visitor_session_id')->constrained('visitor_sessions')->cascadeOnDelete();
            $table->foreignUuid('visitor_device_id')->constrained('visitor_devices')->cascadeOnDelete();

            $table->string('source', 10)->default('client');   // client (navigateur) ou server (requête HTTP)
            $table->string('type', 40);                         // click, input, scroll, submit, request…
            $table->string('target', 500)->nullable();          // élément ou URL visé
            $table->string('label', 255)->nullable();           // texte visible, nom du champ…
            $table->jsonb('data')->nullable();                  // détails de l'événement
            $table->unsignedInteger('page_time_ms')->nullable(); // temps écoulé depuis l'ouverture de la page
            $table->timestamp('occurred_at')->index();
            $table->timestamp('created_at')->nullable();

            $table->index(['visitor_page_view_id', 'occurred_at']);
            $table->index(['visitor_session_id', 'occurred_at']);
            $table->index(['type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_events');
        Schema::dropIfExists('visitor_page_views');
        Schema::dropIfExists('visitor_sessions');
        Schema::dropIfExists('visitor_devices');
    }
};
