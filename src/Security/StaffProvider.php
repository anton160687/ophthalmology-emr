<?php

declare(strict_types=1);

namespace App\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<Staff> */
final readonly class StaffProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    public function __construct(private Connection $db)
    {
    }

    public function loadUserByIdentifier(string $identifier): Staff
    {
        $row = $this->db->fetchAssociative('SELECT * FROM staff WHERE email = ?', [$identifier]);
        if ($row === false) {
            $error = new UserNotFoundException();
            $error->setUserIdentifier($identifier);
            throw $error;
        }

        return new Staff(
            (int) $row['id'], (string) $row['email'], (string) $row['display_name'],
            (string) $row['role'], (string) $row['password_hash'],
        );
    }

    public function refreshUser(UserInterface $user): Staff
    {
        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return $class === Staff::class;
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof Staff) {
            throw new UnsupportedUserException('Expected a staff account.');
        }

        $this->db->executeStatement(
            'UPDATE staff SET password_hash = ? WHERE id = ? AND password_hash = ?',
            [$newHashedPassword, $user->id, $user->getPassword()],
        );
    }
}
