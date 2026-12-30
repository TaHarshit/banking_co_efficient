<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class BankManager extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'bank_managers';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'business_id',
        'name',
        'email',
        'password',
        'phone',
        'department',
        'status',
        'password_setup_token',
        'password_setup_expires_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'password_setup_token',
        'mfa_secret',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'password_setup_expires_at' => 'datetime',
            'mfa_secret' => 'encrypted',
            'mfa_enabled_at' => 'datetime',
        ];
    }

    /**
     * Get the business that this manager belongs to.
     */
    public function business()
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    /**
     * Get the users (employees and business-code users) assigned to this manager.
     */
    public function assignedUsers()
    {
        return $this->belongsToMany(User::class, 'bank_manager_user', 'bank_manager_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * Get IDs of users assigned to this manager within the same business.
     *
     * @return array<int, int>
     */
    public function assignedUserIds(): array
    {
        return $this->assignedUsers()
            ->where('users.business_id', $this->business_id)
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Check if the manager is active.
     */
    public function isActive(): bool
    {
        return (int) $this->status === 1;
    }

    /**
     * Generate a one-time password setup/reset token valid for 72 hours.
     */
    public function generatePasswordSetupToken(): string
    {
        $token = \Illuminate\Support\Str::random(64);
        $this->password_setup_token = hash('sha256', $token);
        $this->password_setup_expires_at = now()->addHours(72);
        $this->save();

        return $token;
    }

    /**
     * Clear the password setup token after use.
     */
    public function clearPasswordSetupToken(): void
    {
        $this->password_setup_token = null;
        $this->password_setup_expires_at = null;
        $this->save();
    }
}
