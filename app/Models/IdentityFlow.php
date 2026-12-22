<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdentityFlow extends Model
{
    use HasUlids;

    public const string RUNNING = 'running';

    public const string WAITING = 'waiting';

    public const string SIGNED_IN = 'signed_in';

    public const string FAILED = 'failed';

    protected $fillable = [
        'identity_client_id',
        'kind',
        'status',
        'steps',
        'next_url',
    ];

    protected function casts(): array
    {
        return [
            'steps'    => 'encrypted:array',
            'next_url' => 'encrypted',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(IdentityClient::class, 'identity_client_id');
    }
}
