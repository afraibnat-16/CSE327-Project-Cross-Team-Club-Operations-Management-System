<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Team;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable // implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'team',
        'phone',
        'active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'team' => Team::class,   // "admin" becomes Team::Admin
            'active' => 'boolean',
        ];
    }

    // Only members who are switched on.
    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    // Sponsors this member is handling.
    public function claimedSponsors(): HasMany
    {
        return $this->hasMany(Sponsor::class, 'claimed_by');
    }

    // Tasks given to this member.
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    // Notes this member wrote.
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    // Things this member did, as recorded in the activity log.
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Get the user's initials
     */
    /** Where this member lands after login (their team's home page). */
    public function homeUrl(): string
    {
        return match ($this->team) {
            Team::Corporate => route('corporate.dashboard', absolute: false),
            Team::Admin => route('admin.dashboard', absolute: false),
            Team::Provision => route('provision.dashboard', absolute: false),
            Team::Coordinator => route('coordinator.dashboard', absolute: false),
            default => route('dashboard', absolute: false),
        };
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }
}
