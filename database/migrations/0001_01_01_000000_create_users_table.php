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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('google_id')->nullable()->unique();
            $table->enum('role', ['warga', 'petugas', 'admin'])->default('warga');
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->decimal('balance', 12, 2)->default(0); // Saldo tabungan digital
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable(); // Nullable untuk login Google OAuth
            $table->rememberToken();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
