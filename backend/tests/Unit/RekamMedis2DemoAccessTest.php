<?php

namespace Tests\Unit;

use App\Services\RekamMedis2DemoAccess;
use Tests\TestCase;

class RekamMedis2DemoAccessTest extends TestCase
{
    public function testOnlyAnExactAllowListedRegistrationCanUseTheDemoRoute()
    {
        config([
            'app.env' => 'demo',
            'simrs.rekam_medis_2_demo_enabled' => true,
            'simrs.rekam_medis_2_demo_registrations' => ['DEMO-REG-001'],
        ]);

        $this->assertTrue(RekamMedis2DemoAccess::allows('DEMO-REG-001'));
        $this->assertFalse(RekamMedis2DemoAccess::allows('DEMO-REG-002'));
        $this->assertFalse(RekamMedis2DemoAccess::allows('demo-reg-001'));
    }

    public function testProductionAndDisabledFeatureRemainBlocked()
    {
        config([
            'app.env' => 'production',
            'simrs.rekam_medis_2_demo_enabled' => true,
            'simrs.rekam_medis_2_demo_registrations' => ['DEMO-REG-001'],
        ]);
        $this->assertFalse(RekamMedis2DemoAccess::allows('DEMO-REG-001'));

        config([
            'app.env' => 'demo',
            'simrs.rekam_medis_2_demo_enabled' => false,
        ]);
        $this->assertFalse(RekamMedis2DemoAccess::allows('DEMO-REG-001'));
    }
}
