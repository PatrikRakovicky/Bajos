<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->json('images')->nullable();

            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('offer_cents')->nullable();
            $table->string('offer_status')->nullable();
            $table->timestamp('offer_responded_at')->nullable();

            $table->timestamps();

            $table->index(['conversation_id', 'id']);
            $table->index(['product_id', 'offer_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
