<?php

use App\Models\IdentityClient;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

it('rolls back after identity sign-ins, removing only the identity users', function () {
    $mylogin = User::factory()->create(['mylogin_id' => 'ML-1']);
    User::factory()->create(['mylogin_id' => null, 'identity_client_id' => IdentityClient::factory()->create()->id, 'identity_sub' => 'A1']);

    Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_12_22_150300_add_identity_columns_to_users_table.php']);

    expect(DB::table('users')->pluck('id')->all())->toBe([$mylogin->id]);
});
