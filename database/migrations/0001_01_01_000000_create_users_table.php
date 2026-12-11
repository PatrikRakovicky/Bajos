<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->string('role')->default('user');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('phone')->nullable();
            $table->string('profile_picture')->nullable();
            $table->string('location')->nullable();
            $table->string('password');

            $table->string('stripe_account_id')->nullable()->unique();
            $table->string('stripe_account_state')->nullable();
            $table->boolean('stripe_transfers_enabled')->default(false);
            $table->boolean('stripe_payouts_enabled')->default(false);

            $table->string('legal_first_name')->nullable();
            $table->string('legal_last_name')->nullable();
            $table->text('birth_date')->nullable();
            $table->text('address_line1')->nullable();
            $table->string('address_city')->nullable();
            $table->string('address_postal_code', 10)->nullable();
            $table->string('bank_last4', 4)->nullable();

            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
