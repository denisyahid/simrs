<?php

namespace App\Services;

class ResumeMedisReportData
{
    /**
     * Prefer registration timestamps from the live SQL registration over the
     * snapshot embedded in the Mongo EMR document. The snapshot is intentionally
     * left unchanged by saveEMR() when an existing form is edited.
     */
    public static function withAuthoritativeRegistrationDates(array $data, $registration)
    {
        if (empty($registration)) {
            return $data;
        }

        if (!isset($data['registrasi']) || !is_array($data['registrasi'])) {
            $data['registrasi'] = [];
        }

        $data['registrasi']['tglregistrasi'] = $registration->tglregistrasi ?? null;
        $data['registrasi']['tglpulang'] = $registration->tglpulang ?? null;

        return $data;
    }

    public static function hasProcedureDetails($details)
    {
        if (!is_array($details)) {
            return false;
        }

        foreach ($details as $detail) {
            if (!is_array($detail)) {
                continue;
            }

            $doctorDescription = trim((string) ($detail['ketTindakanDokter'] ?? ''));
            $icd9Label = trim((string) ($detail['diagnosaIcd9']['label'] ?? ''));
            if ($doctorDescription !== '' || $icd9Label !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Adapt the normalized SQL procedure rows to the shape used by the EMR
     * report template when the Mongo resume snapshot has no saved procedures.
     */
    public static function mapProcedureRows($rows)
    {
        $details = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $description = trim((string) ($row['keterangantindakan'] ?? ''));
            $code = trim((string) ($row['kddiagnosatindakan'] ?? ''));
            $name = trim((string) ($row['namadiagnosatindakan'] ?? ''));

            if ($description === '' && $code === '' && $name === '') {
                continue;
            }

            $detail = [
                'ketTindakanDokter' => $description,
            ];

            if ($code !== '' || $name !== '') {
                $detail['diagnosaIcd9'] = [
                    'label' => $code . '--' . $name,
                ];
            }

            $details[] = $detail;
        }

        return $details;
    }
}
