<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bandeja de webhooks verificados: se guardan antes de responder 200.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('hash', 64)->unique();
            $table->json('payload');
            $table->string('status', 16)->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('recordatorios', function (Blueprint $table) {
            $table->string('whatsapp_message_id')->nullable()->index();
            $table->string('whatsapp_estado', 16)->nullable(); // enviado|entregado|leido|fallido
            $table->string('whatsapp_error')->nullable();
            $table->timestamp('whatsapp_estado_at')->nullable();
        });

        Schema::table('talleres', function (Blueprint $table) {
            $table->string('zernio_account_id')->nullable()->index();
            $table->boolean('zernio_necesita_reconexion')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            $table->dropColumn(['zernio_account_id', 'zernio_necesita_reconexion']);
        });

        Schema::table('recordatorios', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_message_id', 'whatsapp_estado', 'whatsapp_error', 'whatsapp_estado_at']);
        });

        Schema::dropIfExists('webhook_events');
    }
};
