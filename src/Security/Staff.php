<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class Staff implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** @var non-empty-string */
    public string $email;

    public function __construct(
        public int $id,
        string $email,
        public string $name,
        public string $role,
        private string $password,
    ) {
        if ($email === '') {
            throw new \InvalidArgumentException('A staff account must have an email address.');
        }

        $this->email = $email;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return ['ROLE_STAFF', 'ROLE_'.$this->role];
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function eraseCredentials(): void
    {
    }

    public function isClinician(): bool
    {
        return $this->role === 'CLINICIAN';
    }
}
