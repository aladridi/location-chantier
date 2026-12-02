<?php
namespace App\Service\PricingStrategy\Calculator;

use App\Entity\Equipment;
use App\Service\PricingStrategy\PricingStrategyInterface;
use App\Service\PricingStrategy\SeasonalPricing;
use DateTimeImmutable;

class PriceCalculator
{
    private array $strategies = [];

    public function __construct(iterable $strategies)
    {
        foreach ($strategies as $strategy) {
            if ($strategy instanceof PricingStrategyInterface) {
                $this->strategies[] = $strategy;
            }
        }
    }

    public function calculate(
        Equipment $equipment,
        int $days,
        ?string $strategyType = null,
        ?DateTimeImmutable $pickupDate = null
    ): PriceBreakdown {
        $strategies = $this->strategies;
        if ($pickupDate !== null) {
            $strategies = array_map(
                static fn ($strategy) => $strategy instanceof SeasonalPricing ? $strategy->forDate($pickupDate) : $strategy,
                $strategies
            );
        }
        $best = null;
        foreach ($strategies as $strategy) {
            if (($strategyType && $strategy->getType() !== $strategyType) || !$strategy->isApplicable($equipment, $days)) {
                continue;
            }

            $breakdown = $strategy->calculateWithBreakdown($equipment, $days);
            if ($strategyType) {
                return $breakdown;
            }
            if ($best === null || $breakdown->getFinalPrice() < $best->getFinalPrice()) {
                $best = $breakdown;
            }
        }

        return $best ?? throw new \RuntimeException(
            $strategyType ? "Stratégie {$strategyType} non applicable" : 'Aucune stratégie de tarification applicable'
        );
    }

    public function calculatePrice(Equipment $equipment, int $days, ?string $strategyType = null): float
    {
        return $this->calculate($equipment, $days, $strategyType)->getFinalPrice();
    }

    public function compareStrategies(Equipment $equipment, int $days): array
    {
        $comparison = [];

        foreach ($this->strategies as $strategy) {
            if ($strategy->isApplicable($equipment, $days)) {
                $breakdown = $strategy->calculateWithBreakdown($equipment, $days);
                $comparison[] = [
                    'strategy' => $strategy->getType(),
                    'label' => $strategy->getLabel(),
                    'description' => $strategy->getDescription(),
                    'price' => $breakdown->getFinalPrice(),
                    'breakdown' => $breakdown->toArray(),
                ];
            }
        }

        // Trier par prix
        usort($comparison, function ($a, $b) {
            return $a['price'] <=> $b['price'];
        });

        return $comparison;
    }

    public function getAvailableStrategies(
        Equipment $equipment,
        int $days
    ): array {
        $available = [];

        foreach ($this->strategies as $strategy) {
            if ($strategy->isApplicable($equipment, $days)) {
                $available[] = [
                    'value' => $strategy->getType(),
                    'label' => $strategy->getLabel(),
                    'description' => $strategy->getDescription(),
                ];
            }
        }

        return $available;
    }
}