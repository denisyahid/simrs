<?php

namespace App\Services;

/** Fail-closed access check for the isolated Rekam Medis 2 demo print route. */
class RekamMedis2DemoAccess
{
    public static function allows($registrationNumber)
    {
        if (!is_string($registrationNumber) && !is_numeric($registrationNumber)) {
            return false;
        }

        $registrationNumber = trim((string) $registrationNumber);
        $environment = strtolower(trim((string) config('app.env', 'production')));
        $allowedRegistrations = config('simrs.rekam_medis_2_demo_registrations', []);

        return $registrationNumber !== ''
            && $environment !== ''
            && !in_array($environment, ['production', 'prod'], true)
            && filter_var(config('simrs.rekam_medis_2_demo_enabled', false), FILTER_VALIDATE_BOOLEAN)
            && is_array($allowedRegistrations)
            && in_array($registrationNumber, $allowedRegistrations, true);
    }
}
