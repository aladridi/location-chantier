<?php

namespace Tests\Unit\Service\PricingStrategy;

use App\Core\Container\Container;
use App\Entity\Category;
use App\Entity\Equipment;
use App\Service\PricingStrategy\Calculator\PriceCalculator;
use PHPUnit\Framework\TestCase;

class PriceCalculatorTest extends TestCase
{
    private function createCalculator(): PriceCalculator
    {
        $container = new Container();

        $configureServices = require __DIR__ . '/../../../../config/services.php';
        $configureServices($container);

        return $container->get(PriceCalculator::class);
    }

    private function createEquipment(): Equipment
    {
        $category = new Category(
            'Excavatrice',
            'excavator'
        );

        return new Equipment(
            'Excavatrice CAT',
            $category,
            100.0
        );
    }

    public function test_it_calculates_weekly_price(): void
    {
        $calculator = $this->createCalculator();
        $equipment = $this->createEquipment();

        $breakdown = $calculator->calculate(
            $equipment,
            7,
            'weekly'
        );

        $this->assertSame(700.0, $breakdown->getBasePrice());
        $this->assertSame(595.0, $breakdown->getPriceAfterStrategy());
        $this->assertSame(535.5, $breakdown->getFinalPrice());
        $this->assertSame('weekly', $breakdown->getStrategy());
    }

    public function test_it_uses_the_pickup_month_for_dated_seasonal_quotes(): void
    {
        $calculator = $this->createCalculator();
        $equipment = $this->createEquipment();

        $winter = $calculator->calculate($equipment, 2, 'seasonal', new \DateTimeImmutable('2027-01-10'));
        $summer = $calculator->calculate($equipment, 2, 'seasonal', new \DateTimeImmutable('2027-07-10'));

        $this->assertSame(170.0, $winter->getPriceAfterStrategy());
        $this->assertSame(260.0, $summer->getPriceAfterStrategy());
    }

    public function test_it_selects_the_cheapest_applicable_strategy_after_promotions(): void
    {
        $calculator = $this->createCalculator();
        $equipment = $this->createEquipment();
        $pickup = new \DateTimeImmutable('2027-07-01');

        $weekly = $calculator->calculate($equipment, 7, pickupDate: $pickup);
        $monthly = $calculator->calculate($equipment, 29, pickupDate: $pickup);

        $this->assertSame('weekly', $weekly->getStrategy());
        $this->assertSame(535.5, $weekly->getFinalPrice());
        $this->assertSame('monthly', $monthly->getStrategy());
        $this->assertSame(1700.0, $monthly->getFinalPrice());
    }
}
