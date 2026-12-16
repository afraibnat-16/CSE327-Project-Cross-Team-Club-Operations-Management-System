<?php

namespace App\Patterns\Proxy;

use App\Enums\Team;
use App\Models\User;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use DomainException;

/** The real work for the Members screen: add, edit and switch members on or off. */
final class MemberService implements MemberServiceInterface
{
    public function __construct(private ActivityLogger $logger) {}

    /** Save a new member. The email must be new and the password at least 8 characters. */
    public function addMember(string $name, string $email, string $password, Team $team, ?string $phone, Actor $actor): int
    {
        if (trim($name) === '') {
            throw new DomainException('Please enter a name.');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Please enter a valid email address.');
        }
        if (User::where('email', $email)->exists()) {
            throw new DomainException('A member with this email already exists.');
        }
        if (strlen($password) < 8) {
            throw new DomainException('The password must be at least 8 characters.');
        }

        // The User model hashes the password by itself.
        $member = User::create([
            'name' => trim($name),
            'email' => $email,
            'password' => $password,
            'team' => $team,
            'phone' => $phone ?: null,
        ]);
        // Members are added by the Coordinator, so there is no email to confirm.
        $member->forceFill(['email_verified_at' => now()])->save();

        $this->logger->log(null, $actor->id, 'member_added', $member->name.' ('.$team->value.')');

        return $member->id;
    }

    /** Change the details. A member who already has work cannot move to another team. */
    public function updateMember(int $userId, string $name, ?string $phone, Team $team, Actor $actor): void
    {
        $member = User::findOrFail($userId);

        if (trim($name) === '') {
            throw new DomainException('Please enter a name.');
        }
        if ($team !== $member->team) {
            if ($member->id === $actor->id) {
                throw new DomainException('You cannot change your own team.');
            }
            if ($member->assignments()->exists()) {
                throw new DomainException($member->name.' already has work. Switch them off instead of changing their team.');
            }
        }

        $member->update(['name' => trim($name), 'phone' => $phone ?: null, 'team' => $team]);

        $this->logger->log(null, $actor->id, 'member_updated', $member->name);
    }

    /** Switch a member off or on. Nobody can switch themselves off. */
    public function setActive(int $userId, bool $active, Actor $actor): void
    {
        $member = User::findOrFail($userId);

        if (! $active && $member->id === $actor->id) {
            throw new DomainException('You cannot switch yourself off.');
        }

        $member->update(['active' => $active]);

        $this->logger->log(null, $actor->id, $active ? 'member_switched_on' : 'member_switched_off', $member->name);
    }
}
