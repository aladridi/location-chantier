<?php
namespace App\Service\Auth;

use App\Entity\User;
use App\Repository\UserRepository;

class AuthService
{
    public function __construct(
        private UserRepository $userRepository,
        private PasswordHasher $passwordHasher,
        private SessionManager $sessionManager
    ) {}

    public function login(string $identifier, string $password): ?User
    {
        $user = $this->userRepository->findByEmail($identifier)
            ?? $this->userRepository->findByUsername($identifier);
        if (!$user || !$user->isActive() || !$this->passwordHasher->verify($password, $user->getPasswordHash())) {
            return null;
        }

        if ($this->passwordHasher->needsRehash($user->getPasswordHash())) {
            $this->userRepository->updatePassword($user->getId(), $this->passwordHasher->hash($password));
        }
        $this->startSession($user);
        return $user;
    }

    public function startSession(User $user): void
    {
        $this->userRepository->updateLastLogin($user->getId());
        $this->sessionManager->regenerateSession();
        $this->sessionManager->login($user);
    }

    public function logout(): void
    {
        $this->sessionManager->logout();
    }

    public function isAuthenticated(): bool
    {
        return $this->sessionManager->isLoggedIn();
    }

    public function getCurrentUser(): ?User
    {
        if (!$this->isAuthenticated()) {
            return null;
        }

        $userId = $this->sessionManager->getUserId();
        if (!$userId) {
            return null;
        }

        $user = $this->userRepository->find($userId);
        return $user?->isActive() ? $user : null;
    }

    public function getCurrentUserData(): ?array
    {
        $user = $this->getCurrentUser();
        return $user ? $user->toArray() : null;
    }

    public function hasRole(string $role): bool
    {
        return $this->sessionManager->hasRole($role);
    }

    public function isAdmin(): bool
    {
        return $this->sessionManager->isAdmin();
    }
}