<?php

return [
    // Keep randomized signature variants disabled outside an explicitly configured demo.
    'rekam_medis_2_demo_enabled' => env('REKAM_MEDIS_2_DEMO_ENABLED', false),
    // Exact synthetic/anonymized registration numbers allowed to use Rekam Medis 2.
    'rekam_medis_2_demo_registrations' => array_values(array_unique(array_filter(
        array_map('trim', explode(',', (string) env('REKAM_MEDIS_2_DEMO_NOREGISTRATIONS', ''))),
        function ($registration) {
            return $registration !== '';
        }
    ))),
];
