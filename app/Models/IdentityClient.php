<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IdentityClient extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'issuer',
        'client_id',
        'client_secret',
        'scopes',
    ];

    protected $hidden = [
        'client_secret',
    ];

    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function flows(): HasMany
    {
        return $this->hasMany(IdentityFlow::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function redirectUri(): string
    {
        return route('identity.callback', $this);
    }

    public function launchUrl(): string
    {
        return route('identity.launch', $this);
    }
}
