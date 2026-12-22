<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_flows', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('identity_client_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('status');
            $table->longText('steps');
            $table->text('next_url')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_flows');
    }
};
