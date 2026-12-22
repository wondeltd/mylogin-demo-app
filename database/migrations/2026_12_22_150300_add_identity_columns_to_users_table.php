<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mylogin_id')->nullable()->change();
            $table->foreignId('identity_client_id')->nullable()->after('auth_target_id')->constrained()->cascadeOnDelete();
            $sub = $table->string('identity_sub')->nullable()->after('identity_client_id');

            if (Schema::getConnection()->getDriverName() === 'mysql') {
                $sub->collation('utf8mb4_bin');
            }

            $table->unique(['identity_client_id', 'identity_sub']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['identity_client_id']);
            $table->dropUnique(['identity_client_id', 'identity_sub']);
            $table->dropColumn(['identity_client_id', 'identity_sub']);
        });

        DB::table('users')->whereNull('mylogin_id')->delete();

        Schema::table('users', function (Blueprint $table) {
            $table->string('mylogin_id')->nullable(false)->change();
        });
    }
};
