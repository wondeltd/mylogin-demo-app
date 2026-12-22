<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Admin extends Authenticatable
{
    use HasFactory;

    protected $fillable = [
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'two_factor_secret',
    ];

    protected function casts(): array
    {
        return [
            'password'                => 'hashed',
            'two_factor_secret'       => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_counter' => 'integer',
        ];
    }

    public function hasFinishedSetup(): bool
    {
        return $this->password !== null;
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }
}
