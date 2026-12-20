<?php

namespace App\Models;

use App\Enums\Stage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// An organization that sponsors a CAP Force event.
class Sponsor extends Model
{
    // Columns that may be filled in one go, e.g. Sponsor::create([...]).
    protected $fillable = [
        'organization_name',
        'type',
        'contact_name',
        'contact_phone',
        'contact_email',
        'agreed_amount',
        'items',
        'setup_needs',
        'requires_electricity',
        'setup_arranged',
        'stage',
        'deal_status',
        'finalized_at',
        'claimed_by',
    ];

    // Default values for a new sponsor, before it is saved.
    protected $attributes = [
        'stage' => 'negotiation',
        'deal_status' => 'negotiating',
        'requires_electricity' => false,
        'setup_arranged' => false,
    ];

    // Turn database values into proper PHP types when we read them.
    protected function casts(): array
    {
        return [
            'stage' => Stage::class,          // "approval" becomes Stage::Approval
            'agreed_amount' => 'decimal:2',
            'finalized_at' => 'datetime',
            'requires_electricity' => 'boolean',
            'setup_arranged' => 'boolean',
        ];
    }

    // The member who is handling this sponsor.
    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    public function representatives(): HasMany
    {
        return $this->hasMany(Representative::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** Finalized, still-active sponsors that no Admin member owns yet. */
    public function scopeNeedsAdminOwner($query)
    {
        return $query->where('deal_status', 'finalized')
            ->whereNotIn('stage', [Stage::Completed->value, Stage::Cancelled->value])
            ->whereDoesntHave('assignments', fn ($assignments) => $assignments->where('team', 'admin')->where('duty', 'owner'));
    }

    /** Logistics or Ready sponsors that have no Provision setup crew yet. */
    public function scopeNeedsCrew($query)
    {
        return $query->whereIn('stage', [Stage::Logistics->value, Stage::Ready->value])
            ->whereDoesntHave('assignments', fn ($assignments) => $assignments->where('team', 'provision')->where('duty', 'crew'));
    }

    /** The Admin member who owns this sponsor's approvals, or null if nobody has claimed it. */
    public function adminOwnerAssignment(): ?Assignment
    {
        return $this->assignments()->where('team', 'admin')->where('duty', 'owner')->first();
    }

    /** The Provision members who set this sponsor's booth up. */
    public function crew()
    {
        return $this->assignments()->where('team', 'provision')->where('duty', 'crew');
    }

    /**
     * Work out setup_arranged from the event days: true only when there is at least
     * one day and EVERY day has a spot and is marked set up. Call this after the
     * days change (Provision marks a day, or Corporate changes the stay dates).
     */
    public function refreshSetupArranged(): void
    {
        $this->load('eventDays');

        $arranged = $this->eventDays->isNotEmpty()
            && $this->eventDays->every(fn ($day) => $day->location !== null && (bool) $day->setup_done);

        if ($arranged !== (bool) $this->setup_arranged) {
            $this->update(['setup_arranged' => $arranged]);
        }
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    public function eventDays(): HasMany
    {
        return $this->hasMany(EventDay::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
