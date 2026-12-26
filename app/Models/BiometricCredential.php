<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiometricCredential extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'credential_id',
        'public_key',
        'public_key_alg',
        'sign_count',
        'device_name',
        'device_token_hash',
        'transports',
        'last_used_at',
    ];

    protected $hidden = [
        'public_key',
        'device_token_hash',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'public_key_alg' => 'integer',
            'sign_count' => 'integer',
            'transports' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * Determine whether this credential has a verified cryptographic public key stored.
     */
    public function hasCryptographicKey(): bool
    {
        return ! empty($this->public_key) && str_contains($this->public_key, 'BEGIN PUBLIC KEY');
    }

    /**
     * Get the user that owns the biometric credential.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
