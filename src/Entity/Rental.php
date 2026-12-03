<?php
namespace App\Entity;

use App\Entity\Enum\RentalStatus;
use App\Entity\Enum\Currency;
use App\Attribute\Table;
use App\Attribute\Column;
use App\Attribute\Id;
use App\Attribute\Relation;

#[Table('rentals')]
class Rental
{
    #[Id]
    #[Column('id')]
    private ?int $id = null;

    #[Relation(Client::class)]
    #[Column('client_id')]
    private ?Client $client;

    #[Relation(User::class)]
    #[Column('renter_id')]
    private ?User $renter = null;

    #[Relation(Equipment::class)]
    #[Column('equipment_id')]
    private Equipment $equipment;

    #[Column('start_date')]
    private \DateTimeImmutable $startDate;

    #[Column('end_date')]
    private \DateTimeImmutable $endDate;

    #[Column('total_price')]
    private float $totalPrice;

    #[Column('currency')]
    private Currency $currency = Currency::EUR;

    #[Column('status')]
    private RentalStatus $status;

    #[Column('test_payment_status')]
    private ?string $testPaymentStatus = null;

    #[Column('test_payment_expires_at')]
    private ?\DateTimeImmutable $testPaymentExpiresAt = null;

    #[Column('is_scheduled')]
    private bool $isScheduled = false;

    #[Column('commission_basis_points')]
    private ?int $commissionBasisPoints = null;

    #[Column('penalty_amount')]
    private float $penaltyAmount = 0;

    #[Column('returned_at')]
    private ?\DateTimeImmutable $returnedAt = null;

    #[Column('notes')]
    private ?string $notes = null;

    #[Column('created_at')]
    private \DateTimeImmutable $createdAt;

    #[Column('updated_at')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        ?Client $client,
        Equipment $equipment,
        \DateTimeImmutable $startDate,
        \DateTimeImmutable $endDate,
        float $totalPrice,
        RentalStatus $status = RentalStatus::PENDING,
        ?string $notes = null,
        ?User $renter = null,
        bool $isScheduled = false,
        ?int $commissionBasisPoints = null
    ) {
        $this->client = $client;
        $this->renter = $renter;
        $this->isScheduled = $isScheduled;
        $this->commissionBasisPoints = $commissionBasisPoints;
        $this->equipment = $equipment;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->totalPrice = $totalPrice;
        $this->currency = $equipment->getCurrency();
        $this->status = $status;
        $this->notes = $notes;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    // Getters
    public function getId(): ?int { return $this->id; }
    public function getClient(): ?Client { return $this->client; }
    public function getRenter(): ?User { return $this->renter; }
    public function getRenterName(): string
    {
        return $this->renter?->getUsername() ?? $this->client?->getDisplayName() ?? '';
    }
    public function getEquipment(): Equipment { return $this->equipment; }
    public function getStartDate(): \DateTimeImmutable { return $this->startDate; }
    public function getEndDate(): \DateTimeImmutable { return $this->endDate; }
    public function getTotalPrice(): float { return $this->totalPrice; }
    public function getCurrency(): Currency { return $this->currency; }
    public function getStatus(): RentalStatus
    {
        return $this->getTestPaymentStatus() === 'expired' ? RentalStatus::CANCELLED : $this->status;
    }
    public function getPenaltyAmount(): float { return $this->penaltyAmount; }
    public function getReturnedAt(): ?\DateTimeImmutable { return $this->returnedAt; }
    public function getNotes(): ?string { return $this->notes; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    public function getCommissionBreakdown(): ?array
    {
        if ($this->commissionBasisPoints === null) {
            return null;
        }

        $totalMinor = $this->currency->minorAmount($this->totalPrice);
        $platformMinor = intdiv($totalMinor * $this->commissionBasisPoints + 5000, 10000);
        $unit = $this->currency->minorPerUnit();

        $breakdown = [
            'rate_basis_points' => $this->commissionBasisPoints,
            'platform_amount_minor' => $platformMinor,
            'owner_amount_minor' => $totalMinor - $platformMinor,
        ];
        if ($unit === 100) {
            $breakdown['platform_amount_cents'] = $platformMinor;
            $breakdown['owner_amount_cents'] = $totalMinor - $platformMinor;
        }

        return $breakdown;
    }

    public function getStatusLabel(): string {
        $payment = $this->getTestPaymentStatus();
        if ($payment === 'pending') {
            return 'En attente de paiement test';
        }
        if ($payment === 'expired') {
            return 'Paiement test expiré';
        }
        return $this->isScheduled && $this->status === RentalStatus::ACTIVE && $this->startDate > new \DateTimeImmutable()
            ? 'Réservée'
            : $this->status->getLabel();
    }

    public function isScheduled(): bool
    {
        return $this->isScheduled;
    }

    public function canBeReturned(): bool
    {
        return $this->status->canBeReturned() && (!$this->isScheduled || $this->startDate <= new \DateTimeImmutable());
    }

    public function getDurationInDays(): int {
        return $this->startDate->diff($this->endDate)->days;
    }

    public function getFormattedDateRange(): string {
        return sprintf(
            'Du %s au %s (%d jours)',
            $this->startDate->format('d/m/Y'),
            $this->endDate->format('d/m/Y'),
            $this->getDurationInDays()
        );
    }

    public function isActive(): bool {
        return $this->getStatus()->isActive();
    }

    public function isReturned(): bool {
        return $this->status === RentalStatus::RETURNED;
    }

    public function isOverdue(): bool {
        return $this->status === RentalStatus::OVERDUE;
    }

    // Setters
    public function setId(int $id): self {
        if ($this->id !== null) {
            throw new \RuntimeException('L\'ID ne peut pas être modifié');
        }
        $this->id = $id;
        return $this;
    }

    public function setNotes(?string $notes): self {
        $this->notes = $notes;
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    public function setStatus(RentalStatus $status): self {
        $this->status = $status;
        $this->updatedAt = new \DateTimeImmutable();
        return $this;
    }

    public function requireTestPayment(\DateTimeImmutable $now): void
    {
        $this->testPaymentStatus = 'pending';
        $this->testPaymentExpiresAt = $now->setTimezone(new \DateTimeZone('UTC'))->modify('+15 minutes');
    }

    private function testPaymentDeadline(): ?\DateTimeImmutable
    {
        return $this->testPaymentExpiresAt === null ? null : new \DateTimeImmutable(
            $this->testPaymentExpiresAt->format('Y-m-d H:i:s'),
            new \DateTimeZone('UTC')
        );
    }

    public function getTestPaymentStatus(?\DateTimeImmutable $now = null): ?string
    {
        if ($this->testPaymentStatus === 'pending' && $this->testPaymentDeadline() <= ($now ?? new \DateTimeImmutable())) {
            return 'expired';
        }
        return $this->testPaymentStatus;
    }

    public function settleTestPayment(bool $approved, \DateTimeImmutable $now): bool
    {
        $status = $this->getTestPaymentStatus($now);
        $outcome = $approved ? 'paid' : 'failed';
        if ($status === $outcome) {
            return false;
        }
        if ($status !== 'pending') {
            throw new \DomainException('Ce paiement test ne peut plus être modifié.');
        }
        $this->testPaymentStatus = $outcome;
        $this->setStatus($approved ? RentalStatus::ACTIVE : RentalStatus::CANCELLED);
        return true;
    }

    // Méthodes métier
    public function confirm(): self {
        if ($this->status !== RentalStatus::PENDING) {
            throw new \RuntimeException('Seule une location en attente peut être confirmée');
        }

        if (!$this->equipment->isAvailable()) {
            throw new \RuntimeException('L\'équipement n\'est plus disponible');
        }

        $this->status = RentalStatus::ACTIVE;
        $this->equipment->markAsRented();
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function return(): self {
        if ($this->isReturned()) {
            throw new \RuntimeException('Cette location a déjà été retournée');
        }

        $wasOverdue = $this->isOverdue();
        $this->status = RentalStatus::RETURNED;
        $this->returnedAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();

        if ($wasOverdue) {
            $days = (new \DateTimeImmutable())->diff($this->endDate)->days;
            $this->penaltyAmount = round($this->totalPrice * 0.10 * $days, $this->currency->decimals());
        }

        return $this;
    }

    public function markAsOverdue(): self {
        if ($this->status !== RentalStatus::ACTIVE) {
            throw new \RuntimeException('Seule une location active peut être marquée en retard');
        }

        $this->status = RentalStatus::OVERDUE;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function markAsDamaged(): self {
        if (!in_array($this->status, [RentalStatus::ACTIVE, RentalStatus::OVERDUE])) {
            throw new \RuntimeException('Seule une location active ou en retard peut être marquée endommagée');
        }

        $this->status = RentalStatus::DAMAGED;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getPricingBreakdown(): ?array {
        return [
            'base_price' => $this->totalPrice,
            'penalty' => $this->penaltyAmount,
            'total' => $this->totalPrice + $this->penaltyAmount,
        ];
    }

    public function toArray(): array {
        return [
            'id' => $this->id,
            'client' => $this->client?->toArray(),
            'client_name' => $this->getRenterName(),
            'equipment' => $this->equipment->toArray(),
            'equipment_name' => $this->equipment->getName(),
            'start_date' => $this->startDate->format('Y-m-d H:i:s'),
            'end_date' => $this->endDate->format('Y-m-d H:i:s'),
            'duration_in_days' => $this->getDurationInDays(),
            'total_price' => $this->totalPrice,
            'currency' => $this->currency->value,
            'penalty_amount' => $this->penaltyAmount,
            'total_with_penalties' => $this->totalPrice + $this->penaltyAmount,
            'status' => $this->getStatus()->value,
            'status_label' => $this->getStatusLabel(),
            'test_payment' => $this->testPaymentStatus === null ? null : [
                'status' => $this->getTestPaymentStatus(),
                'expires_at' => $this->testPaymentDeadline()?->format(DATE_ATOM),
            ],
            'is_active' => $this->isActive(),
            'is_returned' => $this->isReturned(),
            'is_overdue' => $this->isOverdue(),
            'returned_at' => $this->returnedAt?->format('Y-m-d H:i:s'),
            'notes' => $this->notes,
            'date_range' => $this->getFormattedDateRange(),
            'created_at' => $this->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $this->updatedAt->format('Y-m-d H:i:s'),
        ];
    }
}
