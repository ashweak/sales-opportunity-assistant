<?php

namespace Tests\Unit;

use App\Services\BundleEvaluator;
use App\Services\Pricing;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class PricingTest extends TestCase
{
    public function test_plan_worked_example(): void
    {
        // P=350, C=220, F=20, r=0 → 110 contribution, 31.43%
        $this->assertSame(11000, Pricing::contribution(35000, 22000, 2000, 0));
        $this->assertSame(3142, Pricing::marginBps(35000, 22000, 2000, 0)); // floored 31.428…%
        $this->assertSame(220000, 20 * Pricing::contribution(35000, 22000, 2000, 0)); // 20 bundles → ₱2,200
    }

    public function test_min_price_rounds_up_to_next_centavo(): void
    {
        // (220+20)/(1-0.2) = 300.00 exactly
        $this->assertSame(30000, Pricing::minPrice(22000, 2000, 0, 2000));
        // (100.01)/(0.7) = 142.871… → 142.88
        $this->assertSame(14288, Pricing::minPrice(10001, 0, 1000, 2000));
        $this->assertTrue(Pricing::passesFloor(14288, 10001, 0, 1000, 2000));
        $this->assertFalse(Pricing::passesFloor(14287, 10001, 0, 1000, 2000));
    }

    public function test_percentage_fee(): void
    {
        // P=350, r=2.5% → fee 8.75; contribution 350*0.975-240 = 101.25
        $this->assertSame(875, Pricing::fee(35000, 250));
        $this->assertSame(10125, Pricing::contribution(35000, 22000, 2000, 250));
    }

    public function test_invalid_denominator_rejected(): void
    {
        $this->assertNull(Pricing::minPrice(1000, 0, 5000, 5000));
        $this->assertNull(Pricing::minPrice(1000, 0, 9000, 2000));
        $this->assertFalse(Pricing::passesFloor(100000, 1, 0, 5000, 5000));
    }

    public function test_negative_contribution_floors(): void
    {
        $this->assertSame(-1, Pricing::contribution(9999, 10000, 0, 0));
        $this->assertSame(-2, Pricing::floorDiv(-3, 2));
        $this->assertSame(2, Pricing::ceilDiv(3, 2));
    }

    public function test_money_parse_and_format(): void
    {
        $this->assertSame(35050, Money::parse('350.5'));
        $this->assertSame(123456, Money::parse('1,234.56'));
        $this->assertNull(Money::parse('1.234'));
        $this->assertNull(Money::parse('abc'));
        $this->assertNull(Money::parse('-5'));
        $this->assertSame('₱1,234.56', Money::format(123456));
        $this->assertSame('−₱0.05', Money::format(-5));
    }

    public function test_proposed_price_never_below_floor_or_above_list(): void
    {
        $this->assertSame(31500, BundleEvaluator::proposePrice(35000, 30000, 1000)); // 10% off 350
        $this->assertSame(33000, BundleEvaluator::proposePrice(35000, 32950, 1000)); // floor wins, rounded up to peso
        $this->assertNull(BundleEvaluator::proposePrice(35000, 36000, 1000));       // floor above list → not worthwhile
    }
}
