<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('wa_message_id', 191)->nullable()->unique();
            $table->string('from_number', 32)->nullable()->index();
            $table->string('to_number', 32)->nullable()->index();
            $table->text('message')->nullable();
            $table->string('message_type', 50)->default('text')->index();
            $table->string('direction', 20)->index(); // incoming | outgoing
            $table->string('status', 30)->default('pending')->index(); // pending | accepted | sent | delivered | read | failed | received
            $table->timestamp('timestamp')->nullable()->index();
            $table->json('response_payload')->nullable();
            $table->timestamps();

            $table->index(['direction', 'status']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
