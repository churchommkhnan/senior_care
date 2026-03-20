<?php
declare(strict_types=1);

/**
 * Member Persona Logic
 *
 * Polymorphism/inheritance:
 * - SeniorPersona and PalPersona share the same interface via MemberPersona base class.
 * - The Visit state machine and controller code can work against the abstract persona,
 *   without needing to know concrete class types.
 */

abstract class MemberPersona
{
    public function __construct(protected array $user, protected ?UserModel $usersModel = null)
    {
    }

    public function userId(): int
    {
        return (int) ($this->user['id'] ?? 0);
    }

    public function displayName(): string
    {
        return (string) ($this->user['display_name'] ?? '');
    }

    /**
     * Returns human-friendly label used in UI.
     */
    abstract public function personaName(): string;

    /**
     * Whether this persona can create service requests.
     */
    abstract public function canRequestService(): bool;

    /**
     * Whether this persona can accept a visit (assign pal / accept request).
     */
    abstract public function canAcceptVisit(): bool;

    /**
     * Whether this persona is allowed to start/live a visit.
     */
    abstract public function canStartVisit(): bool;

    /**
     * Whether this persona is allowed to mark a visit completed.
     */
    abstract public function canCompleteVisit(): bool;

    /**
     * Safety / escalation authority.
     *
     * - Seniors and their proxies can trigger panic.
     * - Verified pals may request welfare checks.
     */
    abstract public function canTriggerPanic(): bool;

    abstract public function canRequestWelfareCheck(): bool;

    /**
     * Used in Pal Discovery UI.
     */
    public function isVerifiedPal(): bool
    {
        return false;
    }
}

final class SeniorPersona extends MemberPersona
{
    public function personaName(): string
    {
        return 'Senior';
    }

    public function canRequestService(): bool
    {
        return true;
    }

    public function canAcceptVisit(): bool
    {
        return false;
    }

    public function canStartVisit(): bool
    {
        return false;
    }

    public function canCompleteVisit(): bool
    {
        return false;
    }

    public function canTriggerPanic(): bool
    {
        return true;
    }

    public function canRequestWelfareCheck(): bool
    {
        return false;
    }
}

final class FamilyProxyPersona extends MemberPersona
{
    public function personaName(): string
    {
        return 'Family Proxy';
    }

    public function canRequestService(): bool
    {
        return true;
    }

    public function canAcceptVisit(): bool
    {
        return false;
    }

    public function canStartVisit(): bool
    {
        return false;
    }

    public function canCompleteVisit(): bool
    {
        return false;
    }

    public function canTriggerPanic(): bool
    {
        return true;
    }

    public function canRequestWelfareCheck(): bool
    {
        return false;
    }
}

final class PalPersona extends MemberPersona
{
    public function personaName(): string
    {
        return 'Pal';
    }

    public function canRequestService(): bool
    {
        return false;
    }

    public function canAcceptVisit(): bool
    {
        return $this->isVerifiedPal();
    }

    public function canStartVisit(): bool
    {
        return $this->isVerifiedPal();
    }

    public function canCompleteVisit(): bool
    {
        return $this->isVerifiedPal();
    }

    public function canTriggerPanic(): bool
    {
        return false;
    }

    public function canRequestWelfareCheck(): bool
    {
        return $this->isVerifiedPal();
    }

    public function isVerifiedPal(): bool
    {
        // Verified pal check is delegated to UserModel for DB backed state.
        if ($this->usersModel === null) {
            return false;
        }
        return $this->usersModel->isVerifiedPal($this->userId());
    }
}

/**
 * Factory: converts user rows into persona objects.
 */
final class MemberPersonaFactory
{
    public function __construct(private UserModel $usersModel)
    {
    }

    /**
     * @param array<string,mixed> $user
     */
    public function fromUser(array $user): MemberPersona
    {
        $role = (string) ($user['role'] ?? 'senior');
        return match ($role) {
            'senior' => new SeniorPersona($user, $this->usersModel),
            'family_proxy' => new FamilyProxyPersona($user, $this->usersModel),
            'pal' => new PalPersona($user, $this->usersModel),
            default => new SeniorPersona($user, $this->usersModel),
        };
    }
}

