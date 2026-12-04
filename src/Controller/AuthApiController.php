<?php
namespace App\Controller;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Entity\User;
use App\Repository\EquipmentRepository;
use App\Service\Auth\AuthService;
use App\Service\Auth\PasswordHasher;
use App\Repository\UserRepository;

class AuthApiController
{
    public function __construct(
        private AuthService $authService,
        private PasswordHasher $passwordHasher,
        private UserRepository $userRepository,
        private EquipmentRepository $equipmentRepository
    ) {}

    public function login(Request $request): Response
    {
        $data = $request->toArray();
        $identifier = $data['identifier'] ?? '';
        $password = $data['password'] ?? '';

        if (!is_string($identifier) || trim($identifier) === '' || !is_string($password) || $password === '') {
            return (new Response())->json([
                'error' => 'Veuillez remplir tous les champs'
            ], 400);
        }

        try {
            $user = $this->authService->login($identifier, $password);


            if (!$user) {
                return (new Response())->json([
                    'error' => 'Identifiant ou mot de passe incorrect'
                ], 401);
            }


            return (new Response())->json([
                'success' => true,
                'data' => [
                    'user' => $this->accountData($user),
                ]
            ]);
        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 400);
        }
    }

    public function register(Request $request): Response
    {
        $data = $request->toArray();
        $username = $data['username'] ?? '';
        $email = $data['email'] ?? '';
        $password = $data['password'] ?? '';
        $passwordConfirm = $data['password_confirm'] ?? '';

        // Validation
        if (!is_string($username) || trim($username) === '' || !is_string($email) || !is_string($password)) {
            return (new Response())->json([
                'error' => 'Tous les champs sont obligatoires'
            ], 400);
        }

        $username = trim($username);
        $email = strtolower(trim($email));
        if (strlen($username) > 100 || strlen($email) > 191 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return (new Response())->json(['error' => 'Identifiant ou adresse e-mail invalide'], 400);
        }

        if ($password !== $passwordConfirm) {
            return (new Response())->json([
                'error' => 'Les mots de passe ne correspondent pas'
            ], 400);
        }

        if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            return (new Response())->json([
                'error' => 'Le mot de passe doit contenir au moins 8 caractères (72 octets maximum)'
            ], 400);
        }

        try {
            // Vérifier si l'email existe déjà
            if ($this->userRepository->findByEmail($email)) {
                return (new Response())->json([
                    'error' => 'Cet email est déjà utilisé'
                ], 400);
            }

            // Vérifier si le username existe déjà
            if ($this->userRepository->findByUsername($username)) {
                return (new Response())->json([
                    'error' => 'Ce nom d\'utilisateur est déjà utilisé'
                ], 400);
            }

            // Créer l'utilisateur
            $passwordHash = $this->passwordHasher->hash($password);
            $user = $this->userRepository->createUser($username, $email, $passwordHash);

            // Connecter automatiquement
            $this->authService->startSession($user);

            return (new Response())->json([
                'success' => true,
                'data' => [
                    'user' => $this->accountData($user),
                ]
            ], 201);
        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 400);
        }
    }

    public function me(Request $request): Response
    {
        $user = $this->authService->getCurrentUser();

        if (!$user) {
            return (new Response())->json([
                'error' => 'Non authentifié'
            ], 401);
        }

        return (new Response())->json([
            'success' => true,
            'data' => $this->accountData($user)
        ]);
    }

    public function logout(Request $request): Response
    {
        $this->authService->logout();

        return (new Response())->json([
            'success' => true,
            'message' => 'Déconnecté avec succès'
        ]);
    }

    private function accountData(User $user): array
    {
        return $user->toArray() + [
            'has_equipment' => $this->equipmentRepository->hasEquipmentForOwner($user->getId()),
        ];
    }

}
