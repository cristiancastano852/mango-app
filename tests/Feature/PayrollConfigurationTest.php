<?php

namespace Tests\Feature;

use Tests\TestCase;

class PayrollConfigurationTest extends TestCase
{
    public function test_kiosk_charge_max_amount_defaults_to_two_million_cop(): void
    {
        $this->assertSame(2_000_000, config('payroll.kiosk_charge_max_amount'));
    }
}
