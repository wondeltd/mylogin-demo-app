<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'mylogin_id',
        'name',
        'email',
        'password',
        'access_token',
        'refresh_token',
        'last_saml_assertion',
        'auth_target_id',
        'identity_client_id',
        'identity_sub',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'last_saml_assertion' => 'json',
    ];

    public function authTarget(): BelongsTo
    {
        return $this->belongsTo(AuthTarget::class);
    }

    public function identityClient(): BelongsTo
    {
        return $this->belongsTo(IdentityClient::class);
    }
}
