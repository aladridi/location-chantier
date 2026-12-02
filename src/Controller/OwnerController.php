<?php

namespace App\Controller;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Repository\UserRepository;

class OwnerController
{
    private const PAGE_SIZE = 25;

    public function __construct(private UserRepository $users) {}

    public function list(Request $request): Response
    {
        $offset = filter_var($request->get('offset', 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($offset === false) {
            return (new Response())->json(['error' => 'Page invalide.'], 400);
        }

        $owners = $this->users->findOwners(self::PAGE_SIZE + 1, $offset);

        return (new Response())->json([
            'success' => true,
            'data' => array_map(static fn (array $owner): array => [
                'id' => (int) $owner['id'],
                'username' => $owner['username'],
                'email' => $owner['email'],
                'active' => (bool) $owner['active'],
                'equipment_count' => (int) $owner['equipment_count'],
                'commission_basis_points' => $owner['commission_basis_points'] === null
                    ? null : (int) $owner['commission_basis_points'],
            ], array_slice($owners, 0, self::PAGE_SIZE)),
            'pagination' => [
                'limit' => self::PAGE_SIZE,
                'offset' => $offset,
                'has_more' => count($owners) > self::PAGE_SIZE,
            ],
        ]);
    }

    public function updateCommission(Request $request, string $id): Response
    {
        $ownerId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$ownerId || !$this->users->ownsEquipment($ownerId)) {
            return (new Response())->json(['error' => 'Propriétaire introuvable.'], 404);
        }

        $data = $request->toArray();
        $basisPoints = $data['commission_basis_points'] ?? null;
        if (!array_key_exists('commission_basis_points', $data)
            || ($basisPoints !== null && (!is_int($basisPoints) || $basisPoints < 0 || $basisPoints > 10000))
        ) {
            return (new Response())->json(['error' => 'La commission doit être comprise entre 0 et 100 %.'], 400);
        }

        $this->users->updateCommission($ownerId, $basisPoints);

        return (new Response())->json(['success' => true, 'data' => ['commission_basis_points' => $basisPoints]]);
    }

}
