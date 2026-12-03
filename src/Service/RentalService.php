<?php
namespace App\Service;

use App\Entity\Equipment;
use App\Entity\Rental;
use App\Entity\RentalPeriod;
use App\Entity\Client;
use App\Entity\User;
use App\Entity\Enum\RentalStatus;
use App\Entity\Enum\Currency;
use App\Core\Database\DatabaseInterface;
use App\Repository\EquipmentRepository;
use App\Repository\RentalRepository;
use App\Repository\CatalogRepository;
use App\Repository\UserRepository;
use App\Service\PricingStrategy\Calculator\PriceCalculator;
use App\Service\PricingStrategy\Calculator\PriceBreakdown;
use App\Core\EventDispatcher\EventDispatcherInterface;

class RentalService
{
    public function __construct(
        private EquipmentRepository $equipmentRepo,
        private RentalRepository $rentalRepo,
        private PriceCalculator $priceCalculator,
        private EventDispatcherInterface $eventDispatcher,
        private ?DatabaseInterface $database = null,
        private ?CatalogRepository $catalog = null,
        private ?UserRepository $users = null
    ) {}

    public function rent(Client $client, int $equipmentId, int $days, ?string $strategyType = null): Rental
    {
        $equipment = $this->equipmentRepo->find($equipmentId);

        if (!$equipment || !$equipment->isAvailable()) {
            throw new \Exception('Matériel indisponible');
        }

        $breakdown = $this->priceCalculator->calculate($equipment, $days, $strategyType);
        $totalPrice = $breakdown->getFinalPrice();

        $rental = new Rental(
            $client,
            $equipment,
            new \DateTimeImmutable(),
            (new \DateTimeImmutable())->modify("+{$days} days"),
            $totalPrice
        );

        $equipment->setAvailable(false);
        $this->equipmentRepo->save($equipment);
        $this->rentalRepo->save($rental);

        $this->eventDispatcher->dispatch('rental.created', [
            'rental' => $rental,
            'breakdown' => $breakdown,
        ]);

        return $rental;
    }

    public function returnEquipment(int $rentalId): void
    {
        $rental = $this->rentalRepo->find($rentalId);

        if (!$rental) {
            throw new \Exception('Location non trouvée');
        }

        if ($rental->getRenter()) {
            $rental = $this->returnMarketplaceRental($rental);
        } else {
            $rental->return();
            $this->rentalRepo->save($rental);
        }

        $this->eventDispatcher->dispatch('rental.returned', [
            'rental' => $rental,
        ]);
    }

    public function rentForUser(User $renter, int $equipmentId, int $days, ?string $strategy): Rental
    {
        $database = $this->database ?? throw new \LogicException('Database required for marketplace rentals');
        $database->beginTransaction();
        try {
            $equipment = $this->equipmentRepo->lockForRental($equipmentId);
            if (!$equipment || !$equipment->getOwnerId() || $equipment->getOwnerId() === $renter->getId()) {
                throw new \DomainException('Ce matériel ne peut pas être loué depuis ce compte');
            }
            if ($this->catalog && !$this->catalog->findPublic($equipmentId)) {
                throw new \DomainException('Annonce introuvable.');
            }
            if ($days < 1) {
                throw new \DomainException('La durée doit être positive.');
            }
            $start = new \DateTimeImmutable();
            $period = new RentalPeriod($start, $start->modify("+{$days} days"));
            if (
                !$equipment->isAvailable() || $equipment->needsMaintenance()
                || $this->rentalRepo->hasOpenRental($equipmentId, immediateOnly: $this->catalog !== null)
                || $this->catalog?->hasRentalOverlap($equipmentId, $period)
                || $this->catalog?->hasBlockOverlap($equipmentId, $period)
            ) {
                throw new \DomainException('Matériel indisponible');
            }
            $breakdown = $this->calculatePrice($equipment, $days, $strategy);
            $currency = $equipment->getCurrency();
            $price = $this->priceInMinorUnits($breakdown, $currency);
            $rental = new Rental(
                null,
                $equipment,
                $start,
                $period->end,
                $price / $currency->minorPerUnit(),
                RentalStatus::ACTIVE,
                renter: $renter,
                commissionBasisPoints: $this->users?->lockCommission($equipment->getOwnerId())
            );
            $equipment->markAsRented();
            $this->equipmentRepo->save($equipment);
            $this->rentalRepo->save($rental);
            $database->commit();
        } catch (\Throwable $error) {
            $database->rollback();
            throw $error;
        }

        $this->eventDispatcher->dispatch('rental.created', ['rental' => $rental, 'breakdown' => $breakdown]);
        return $rental;
    }

    public function quoteReservation(User $renter, int $equipmentId, RentalPeriod $period): array
    {
        $equipment = $this->bookableEquipment($renter, $equipmentId, $period, $this->equipmentRepo->find($equipmentId));
        $breakdown = $this->calculatePrice($equipment, $period->days(), pickupDate: $period->start);
        $currency = $equipment->getCurrency();
        $price = $this->priceInMinorUnits($breakdown, $currency);
        $quote = [
            'days' => $period->days(),
            'currency' => $currency->value,
            'amount_minor' => $price,
            'total_price' => $price / $currency->minorPerUnit(),
        ];
        if ($currency === Currency::EUR) {
            $quote['price_cents'] = $price;
        }

        return $quote;
    }

    public function reserveForDates(
        User $renter,
        int $equipmentId,
        RentalPeriod $period,
        int $quotedAmount,
        Currency $quotedCurrency = Currency::EUR,
        bool $simulatePayment = false
    ): Rental
    {
        $database = $this->database ?? throw new \LogicException('Database required for marketplace rentals');
        $database->beginTransaction();
        try {
            $equipment = $this->bookableEquipment($renter, $equipmentId, $period, $this->equipmentRepo->lockForRental($equipmentId));
            $breakdown = $this->calculatePrice($equipment, $period->days(), pickupDate: $period->start);
            $currency = $equipment->getCurrency();
            $price = $this->priceInMinorUnits($breakdown, $currency);
            if ($currency !== $quotedCurrency || $price !== $quotedAmount) {
                throw new \DomainException('Le tarif a changé. Recalcule le prix avant de confirmer.');
            }
            $requiresPayment = $simulatePayment && $currency === Currency::TND && $price > 0;

            $rental = new Rental(
                null,
                $equipment,
                $period->start,
                $period->end,
                $price / $currency->minorPerUnit(),
                $requiresPayment ? RentalStatus::PENDING : RentalStatus::ACTIVE,
                renter: $renter,
                isScheduled: true,
                commissionBasisPoints: $this->users?->lockCommission($equipment->getOwnerId())
            );
            if ($requiresPayment) {
                $rental->requireTestPayment(new \DateTimeImmutable());
            }
            $this->rentalRepo->save($rental);
            $database->commit();
        } catch (\Throwable $error) {
            $database->rollback();
            throw $error;
        }

        if (!$requiresPayment) {
            $this->eventDispatcher->dispatch('rental.created', ['rental' => $rental, 'breakdown' => $breakdown]);
        }
        return $rental;
    }

    public function settleTestPayment(User $renter, int $rentalId, bool $approved): Rental
    {
        $rental = $this->rentalRepo->find($rentalId);
        if (!$rental || $rental->getRenter()?->getId() !== $renter->getId() || $rental->getTestPaymentStatus() === null) {
            throw new \OutOfBoundsException('Paiement test introuvable.');
        }

        $database = $this->database ?? throw new \LogicException('Database required for test payments');
        $database->beginTransaction();
        try {
            $this->equipmentRepo->lockForRental($rental->getEquipment()->getId());
            $rental = $this->rentalRepo->find($rentalId);
            if (!$rental || $rental->getRenter()?->getId() !== $renter->getId()) {
                throw new \OutOfBoundsException('Paiement test introuvable.');
            }
            $changed = $rental->settleTestPayment($approved, new \DateTimeImmutable());
            if ($changed) {
                $this->rentalRepo->save($rental);
            }
            $database->commit();
        } catch (\Throwable $error) {
            $database->rollback();
            throw $error;
        }

        if ($changed && $approved) {
            $this->eventDispatcher->dispatch('rental.created', ['rental' => $rental]);
        }
        return $rental;
    }

    private function bookableEquipment(User $renter, int $equipmentId, RentalPeriod $period, ?Equipment $equipment): Equipment
    {
        $catalog = $this->catalog ?? throw new \LogicException('Catalog required for dated reservations');
        if (!$equipment?->getOwnerId() || !$catalog->findPublic($equipmentId)) {
            throw new \OutOfBoundsException('Annonce introuvable.');
        }
        if ($equipment->getOwnerId() === $renter->getId()) {
            throw new \DomainException('Tu ne peux pas réserver ton propre matériel.');
        }
        if (!$equipment->isAvailable() || $equipment->needsMaintenance()
            || $catalog->hasRentalOverlap($equipmentId, $period) || $catalog->hasBlockOverlap($equipmentId, $period)
        ) {
            throw new \DomainException('Le matériel est indisponible sur ces dates.');
        }

        return $equipment;
    }

    private function calculatePrice(
        Equipment $equipment,
        int $days,
        ?string $strategy = null,
        ?\DateTimeImmutable $pickupDate = null
    ): PriceBreakdown {
        try {
            return $this->priceCalculator->calculate($equipment, $days, $strategy, $pickupDate);
        } catch (\RuntimeException $error) {
            throw new \DomainException('Aucun tarif applicable pour cette durée', previous: $error);
        }
    }

    private function priceInMinorUnits(PriceBreakdown $breakdown, Currency $currency): int
    {
        $total = $breakdown->getFinalPrice();
        if (!is_finite($total) || $total < 0 || $total >= 100000000) {
            throw new \DomainException('Le montant dépasse la limite de réservation.');
        }

        return $currency->minorAmount($total);
    }

    private function returnMarketplaceRental(Rental $rental): Rental
    {
        $database = $this->database ?? throw new \LogicException('Database required for marketplace rentals');
        $database->beginTransaction();
        try {
            $equipment = $this->equipmentRepo->lockForRental($rental->getEquipment()->getId());
            $currentRental = $this->rentalRepo->find($rental->getId());
            if (!$equipment || !$currentRental || !$currentRental->canBeReturned()) {
                throw new \DomainException('Cette location ne peut pas être retournée');
            }
            $currentRental->return();
            $this->rentalRepo->save($currentRental);
            if (!$currentRental->isScheduled() && !$equipment->needsMaintenance()) {
                $equipment->setAvailable(true);
                $this->equipmentRepo->save($equipment);
            }
            $database->commit();
            return $currentRental;
        } catch (\Throwable $error) {
            $database->rollback();
            throw $error;
        }
    }

    public function getRentalsForUser(int $userId): array
    {
        return $this->rentalRepo->findForUser($userId);
    }

    public function getAllRentals(): array
    {
        return $this->rentalRepo->findAll();
    }

    public function getRental(int $id): ?Rental
    {
        return $this->rentalRepo->find($id);
    }

    public function estimatePrice(int $equipmentId, int $days, ?string $strategyType = null): array
    {
        $equipment = $this->equipmentRepo->find($equipmentId);

        if (!$equipment) {
            throw new \Exception('Matériel non trouvé');
        }

        $breakdown = $this->priceCalculator->calculate($equipment, $days, $strategyType);
        $comparison = $this->priceCalculator->compareStrategies($equipment, $days);

        return [
            'currency' => $equipment->getCurrency()->value,
            'breakdown' => $breakdown->toArray(),
            'comparison' => $comparison,
            'best_price' => $breakdown->getFinalPrice(),
        ];
    }

    public function checkOverdueRentals(): void
    {
        $overdue = $this->rentalRepo->findOverdue();

        foreach ($overdue as $rental) {
            $rental->markAsOverdue();
            $this->rentalRepo->save($rental);

            $this->eventDispatcher->dispatch('rental.overdue', [
                'rental' => $rental,
            ]);
        }
    }

    // ✅ AJOUT DE LA MÉTHODE getStatistics()
    public function getStatistics(Currency $currency = Currency::EUR): array
    {
        return $this->rentalRepo->getStatistics($currency);
    }

    // ✅ AJOUT DE LA MÉTHODE getRecentRentals()
    public function getRecentRentals(int $limit = 5): array
    {
        return $this->rentalRepo->findBy([], ['created_at' => 'DESC'], $limit);
    }

    public function getRentalsEndingSoon(): array
    {
        return $this->rentalRepo->findEndingSoon(new \DateTimeImmutable());
    }

    // ✅ AJOUT DE LA MÉTHODE getMonthlyRevenue()
    public function getMonthlyRevenue(int $months = 12): array
    {
        return $this->rentalRepo->getMonthlyRevenue($months);
    }

    public function getMonthlyBookingAmounts(int $months, Currency $currency = Currency::EUR): array
    {
        return $this->rentalRepo->getMonthlyBookingAmounts($months, $currency);
    }

}
