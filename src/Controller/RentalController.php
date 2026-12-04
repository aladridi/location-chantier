<?php
namespace App\Controller;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Entity\Rental;
use App\Entity\Enum\Currency;
use App\Entity\User;
use App\Service\RentalService;
use App\Service\Payment\IpayTestMode;
use App\Repository\EquipmentRepository;
use App\Repository\CatalogRepository;
use App\Service\PricingStrategy\Calculator\PriceCalculator;

class RentalController
{
    public function __construct(
        private RentalService $rentalService,
        private EquipmentRepository $equipmentRepo,
        private PriceCalculator $priceCalculator,
        private CatalogRepository $catalog
    ) {}

    public function list(Request $request): Response
    {
        try {
            $user = $request->getUser();
            $rentals = $user->isAdmin()
                ? $this->rentalService->getAllRentals()
                : $this->rentalService->getRentalsForUser($user->getId());

            return (new Response())->json([
                'success' => true,
                'data' => array_map(fn(Rental $rental) => $this->serializeRental($rental, $user), $rentals)
            ]);
        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, int $id): Response
    {
        try {
            $rental = $this->rentalService->getRental($id);

            $user = $request->getUser();
            if (!$rental || (!$this->canManage($rental, $user) && $rental->getRenter()?->getId() !== $user->getId())) {
                return (new Response())->json([
                    'error' => 'Location non trouvée'
                ], 404);
            }

            return (new Response())->json([
                'success' => true,
                'data' => $this->serializeRental($rental, $user) + [
                    'can_simulate_payment' => IpayTestMode::enabledFor($request)
                        && $rental->getRenter()?->getId() === $user->getId()
                        && $rental->getTestPaymentStatus() === 'pending',
                ]
            ]);
        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function simulatePayment(Request $request, int $id): Response
    {
        if (!IpayTestMode::enabledFor($request)) {
            return (new Response())->json(['error' => 'Paiement test introuvable.'], 404);
        }
        $outcome = $request->toArray()['outcome'] ?? null;
        if (!in_array($outcome, ['paid', 'failed'], true)) {
            return (new Response())->json(['error' => 'Résultat de paiement test invalide.'], 400);
        }
        $user = $request->getUser();
        try {
            $rental = $this->rentalService->settleTestPayment($user, $id, $outcome === 'paid');
        } catch (\OutOfBoundsException $error) {
            return (new Response())->json(['error' => $error->getMessage()], 404);
        } catch (\DomainException $error) {
            return (new Response())->json(['error' => $error->getMessage()], 409);
        }
        return (new Response())->json(['success' => true, 'data' => $this->serializeRental($rental, $user)]);
    }

    public function create(Request $request): Response
    {
        $data = $request->toArray();
        $equipmentId = filter_var($data['equipment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $days = filter_var($data['days'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $strategy = $data['strategy'] ?? null;
        if (!$equipmentId || !$days || ($strategy !== null && !is_string($strategy))) {
            return (new Response())->json(['error' => 'Équipement ou durée invalide'], 400);
        }

        try {
            $rental = $this->rentalService->rentForUser($request->getUser(), $equipmentId, $days, $strategy);

            return (new Response())->json([
                'success' => true,
                'data' => [
                    'rental' => $this->serializeRental($rental, $request->getUser()),
                    'pricing_breakdown' => $rental->getPricingBreakdown(),
                ]
            ], 201);

        } catch (\DomainException $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 400);
        }
    }

    public function estimate(Request $request): Response
    {
        $equipmentId = filter_var($request->get('equipment_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $days = filter_var($request->get('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $strategy = $request->get('strategy');
        if (!$equipmentId || !$days || ($strategy !== null && !is_string($strategy))) {
            return (new Response())->json(['error' => 'Équipement ou durée invalide'], 400);
        }
        $equipment = $this->equipmentRepo->find($equipmentId);
        if (!$equipment?->getOwnerId() || !$this->catalog->findPublic($equipmentId)) {
            return (new Response())->json(['error' => 'Équipement non trouvé'], 404);
        }

        try {
            $estimation = $this->rentalService->estimatePrice($equipmentId, $days, $strategy);

            return (new Response())->json([
                'success' => true,
                'data' => $estimation
            ]);

        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 400);
        }
    }

    public function compare(Request $request): Response
    {
        $data = $request->toArray();

        try {
            $equipment = $this->equipmentRepo->find((int) $data['equipment_id']);
            if (!$equipment) {
                throw new \Exception('Équipement non trouvé');
            }

            $comparison = $this->priceCalculator->compareStrategies(
                $equipment,
                (int) $data['days']
            );

            return (new Response())->json([
                'success' => true,
                'data' => $comparison
            ]);

        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 400);
        }
    }

    // ✅ AJOUT DE LA MÉTHODE stats()
    public function stats(Request $request): Response
    {
        $currency = $this->requestedCurrency($request);
        if ($currency === null) {
            return (new Response())->json(['error' => 'Devise invalide.'], 400);
        }

        try {
            $stats = $this->rentalService->getStatistics($currency);

            return (new Response())->json([
                'success' => true,
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // ✅ AJOUT DE LA MÉTHODE recent()
    public function recent(Request $request): Response
    {
        try {
            $limit = (int) $request->get('limit', 5);
            $rentals = $this->rentalService->getRecentRentals($limit);

            return (new Response())->json([
                'success' => true,
                'data' => array_map(fn($r) => [
                    'id' => $r->getId(),
                    'client_name' => $r->getRenterName(),
                    'equipment_name' => $r->getEquipment()->getName(),
                    'start_date' => $r->getStartDate()->format('Y-m-d H:i:s'),
                    'end_date' => $r->getEndDate()->format('Y-m-d H:i:s'),
                    'date_range' => $r->getFormattedDateRange(),
                    'status' => $r->getStatus()->value,
                    'status_label' => $r->getStatusLabel(),
                    'total_price' => $r->getTotalPrice(),
                ], $rentals)
            ]);
        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function endingSoon(Request $request): Response
    {
        return (new Response())->json([
            'success' => true,
            'data' => $this->rentalService->getRentalsEndingSoon(),
        ]);
    }

    // ✅ AJOUT DE LA MÉTHODE monthlyRevenue()
    public function monthlyRevenue(Request $request): Response
    {
        try {
            $months = (int) $request->get('months', 12);
            $revenue = $this->rentalService->getMonthlyRevenue($months);

            return (new Response())->json([
                'success' => true,
                'data' => $revenue
            ]);
        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function monthlyBookingAmounts(Request $request): Response
    {
        $months = filter_var($request->get('months', 12), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 24],
        ]);
        if ($months === false) {
            return (new Response())->json(['error' => 'Choisis une période de 1 à 24 mois.'], 400);
        }

        $currency = $this->requestedCurrency($request);
        if ($currency === null) {
            return (new Response())->json(['error' => 'Devise invalide.'], 400);
        }
        return (new Response())->json([
            'success' => true,
            'data' => $this->rentalService->getMonthlyBookingAmounts($months, $currency),
        ]);
    }

    private function requestedCurrency(Request $request): ?Currency
    {
        $currency = $request->get('currency', Currency::EUR->value);

        return is_string($currency) ? Currency::tryFrom($currency) : null;
    }

    // ✅ AJOUT DE LA MÉTHODE return()
    public function return(Request $request, int $id): Response
    {
        try {
            $rental = $this->rentalService->getRental($id);
            if (!$rental || !$this->canManage($rental, $request->getUser())) {
                return (new Response())->json(['error' => 'Location non trouvée'], 404);
            }
            $this->rentalService->returnEquipment($id);

            return (new Response())->json([
                'success' => true,
                'message' => 'Équipement retourné avec succès'
            ]);
        } catch (\Exception $e) {
            return (new Response())->json([
                'error' => $e->getMessage()
            ], 400);
        }
    }

    private function canManage(Rental $rental, User $user): bool
    {
        return $user->isAdmin()
            || ($rental->getRenter() !== null && $rental->getEquipment()->getOwnerId() === $user->getId());
    }

    private function serializeRental(Rental $rental, User $user): array
    {
        $data = $rental->toArray();
        $data['start_at'] = $rental->getStartDate()->format(DATE_ATOM);
        $data['end_at'] = $rental->getEndDate()->format(DATE_ATOM);
        $data['can_manage'] = $this->canManage($rental, $user);
        $data['can_return'] = $data['can_manage'] && $rental->canBeReturned();
        if ($data['can_manage']) {
            $data['commission'] = $rental->getCommissionBreakdown();
        }
        if (!$user->isAdmin()) {
            unset($data['client'], $data['equipment']['serial_number']);
        }
        return $data;
    }
}
