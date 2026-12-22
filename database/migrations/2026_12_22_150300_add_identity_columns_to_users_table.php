<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mylogin_id')->nullable()->change();
            $table->foreignId('identity_client_id')->nullable()->after('auth_target_id')->constrained()->cascadeOnDelete();
            $table->string('identity_sub')->nullable()->after('identity_client_id');
            $table->unique(['identity_client_id', 'identity_sub']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['identity_client_id', 'identity_sub']);
            $table->dropConstrainedForeignId('identity_client_id');
            $table->dropColumn('identity_sub');
            $table->string('mylogin_id')->nullable(false)->change();
        });
    }
};
