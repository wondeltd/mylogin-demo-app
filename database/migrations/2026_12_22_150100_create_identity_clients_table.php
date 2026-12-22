<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_clients', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('issuer');
            $table->string('client_id');
            $table->text('client_secret');
            $table->string('scopes')->default('openid profile email');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_clients');
    }
};
