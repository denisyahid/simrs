<?php

namespace App\Services;

class ResumeMedisReportData
{
    /**
     * Prefer registration timestamps from the live SQL registration over the
     * snapshot embedded in the Mongo EMR document. The snapshot is intentionally
     * left unchanged by saveEMR() when an existing form is edited.
     */
    public static function withAuthoritativeRegistrationDates($data, $registration)
    {
        if (empty($registration)) {
            return $data;
        }

        $data = self::toArray($data);
        $registrationSnapshot = self::toArray($data['registrasi'] ?? []);
        $registrationSnapshot['tglregistrasi'] = $registration->tglregistrasi ?? null;
        $registrationSnapshot['tglpulang'] = $registration->tglpulang ?? null;
        $data['registrasi'] = $registrationSnapshot;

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
     * Merge normalized SQL procedure rows with the Mongo resume snapshot.
     * SQL contains the saved free-text description (for example, "Eksisi") and
     * can fill an incomplete Mongo row that only retained its ICD-9 selection.
     */
    public static function mergeProcedureRows($existingDetails, $rows)
    {
        $existingDetails = self::normalizeProcedureDetails($existingDetails);
        $databaseDetails = self::mapProcedureRows($rows);
        if (!$databaseDetails) {
            return self::fillMissingProcedureDescriptions($existingDetails);
        }
        if (!$existingDetails) {
            return self::fillMissingProcedureDescriptions($databaseDetails);
        }

        $merged = [];
        $consumedDatabaseRows = [];
        foreach ($existingDetails as $existingDetail) {
            if (!is_array($existingDetail)) {
                $merged[] = $existingDetail;
                continue;
            }

            foreach ($databaseDetails as $databaseIndex => $databaseDetail) {
                if (isset($consumedDatabaseRows[$databaseIndex])
                    || !self::procedureRowsMatch($existingDetail, $databaseDetail)) {
                    continue;
                }

                if (trim((string) ($existingDetail['ketTindakanDokter'] ?? '')) === '') {
                    $existingDetail['ketTindakanDokter'] = $databaseDetail['ketTindakanDokter'] ?? '';
                }
                if (empty($existingDetail['diagnosaIcd9']['label'])
                    && !empty($databaseDetail['diagnosaIcd9']['label'])) {
                    $existingDetail['diagnosaIcd9'] = $databaseDetail['diagnosaIcd9'];
                }
                $consumedDatabaseRows[$databaseIndex] = true;
                break;
            }

            $merged[] = $existingDetail;
        }

        foreach ($databaseDetails as $databaseIndex => $databaseDetail) {
            if (!isset($consumedDatabaseRows[$databaseIndex])) {
                $merged[] = $databaseDetail;
            }
        }

        return self::fillMissingProcedureDescriptions($merged);
    }

    /** Normalize Mongo document rows and their nested ICD-9 selection for report templates. */
    private static function normalizeProcedureDetails($details)
    {
        $details = array_values(self::toArray($details));
        foreach ($details as $index => $detail) {
            if (is_object($detail)) {
                $detail = self::toArray($detail);
            }
            if (is_array($detail) && isset($detail['diagnosaIcd9']) && is_object($detail['diagnosaIcd9'])) {
                $detail['diagnosaIcd9'] = self::toArray($detail['diagnosaIcd9']);
            }
            $details[$index] = $detail;
        }

        return $details;
    }

    /**
     * A resume snapshot may contain only the selected ICD-9 action. Use its
     * readable diagnosis name when neither SQL nor the snapshot has free text.
     */
    private static function fillMissingProcedureDescriptions($details)
    {
        foreach ($details as $index => $detail) {
            if (!is_array($detail)
                || trim((string) ($detail['ketTindakanDokter'] ?? '')) !== '') {
                continue;
            }

            $diagnosis = self::toArray($detail['diagnosaIcd9'] ?? []);
            $label = trim((string) ($diagnosis['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $labelParts = explode('--', $label, 2);
            $description = trim((string) ($labelParts[1] ?? ''));
            if ($description === '') {
                $description = trim((string) ($labelParts[0] ?? ''));
            }
            if ($description !== '') {
                $details[$index]['ketTindakanDokter'] = $description;
            }
        }

        return $details;
    }

    /**
     * Adapt normalized SQL procedure rows to the shape used by the EMR report.
     * If the free-text action is empty, the master procedure name is still a
     * meaningful doctor-action description and should not be hidden under ICD-9.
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

            if ($description === '') {
                $description = $name !== '' ? $name : $code;
            }

            $detail = [
                'ketTindakanDokter' => $description,
            ];

            if ($code !== '' || $name !== '') {
                $label = $code !== '' && $name !== ''
                    ? $code . '--' . $name
                    : ($code !== '' ? $code : $name);
                $detail['diagnosaIcd9'] = [
                    'label' => $label,
                ];
            }

            $details[] = $detail;
        }

        return $details;
    }

    private static function procedureRowsMatch(array $left, array $right)
    {
        $leftLabel = self::normalizeProcedureText($left['diagnosaIcd9']['label'] ?? '');
        $rightLabel = self::normalizeProcedureText($right['diagnosaIcd9']['label'] ?? '');
        if ($leftLabel !== '' && $rightLabel !== '') {
            return $leftLabel === $rightLabel;
        }

        $leftDescription = self::normalizeProcedureText($left['ketTindakanDokter'] ?? '');
        $rightDescription = self::normalizeProcedureText($right['ketTindakanDokter'] ?? '');

        return $leftDescription !== '' && $leftDescription === $rightDescription;
    }

    private static function normalizeProcedureText($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = strtolower(preg_replace('/\s+/u', ' ', $value));

        return preg_replace('/\s*--\s*/', '--', $value);
    }

    private static function toArray($value)
    {
        if (is_array($value)) {
            return $value;
        }

        if ($value instanceof \Traversable) {
            return iterator_to_array($value, true);
        }

        return is_object($value) ? get_object_vars($value) : [];
    }
}
