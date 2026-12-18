<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

class SpriAutoCreationData
{
    private const LOCAL_TIMEZONE = 'Asia/Jakarta';

    /**
     * Return the application-local calendar date for a billing or CPPT value.
     * Mongo dates can arrive as BSON UTCDateTime instances or ISO strings with
     * a UTC offset, while legacy CPPT timestamps are often local-time strings.
     */
    public static function dateOnly($value)
    {
        $date = self::toDateTime($value);

        return $date ? $date->setTimezone(new DateTimeZone(self::LOCAL_TIMEZONE))->format('Y-m-d') : null;
    }

    /**
     * Pick the latest non-empty doctor's CPPT written on the billing entry date.
     * The caller scopes rows to the registration and doctor flag before passing
     * them in. A CPPT's authored tgl is preferred; created_at is only a fallback
     * for older records where tgl is missing or invalid.
     */
    public static function findDoctorCpptForDate($rows, $billingDate)
    {
        $targetDate = self::dateOnly($billingDate);
        if ($targetDate === null) {
            return null;
        }

        $matches = [];
        foreach ($rows as $index => $row) {
            $row = self::rowToArray($row);
            if (!$row) {
                continue;
            }

            $cpptDate = self::dateOnly($row['tgl'] ?? null);
            if ($cpptDate === null) {
                $cpptDate = self::dateOnly($row['created_at'] ?? null);
            }
            if ($cpptDate !== $targetDate) {
                continue;
            }

            $row['_spri_sort_timestamp'] = self::timestamp($row['created_at'] ?? ($row['tgl'] ?? null));
            $row['_spri_original_index'] = (int) $index;
            $matches[] = $row;
        }

        if (!$matches) {
            return null;
        }

        usort($matches, function ($left, $right) {
            $timestampOrder = ($right['_spri_sort_timestamp'] ?? 0) <=> ($left['_spri_sort_timestamp'] ?? 0);
            if ($timestampOrder !== 0) {
                return $timestampOrder;
            }

            return ($left['_spri_original_index'] ?? 0) <=> ($right['_spri_original_index'] ?? 0);
        });

        // Prefer the most recent CPPT with a usable A or P section. If all
        // matching notes are blank, still report that the date had a CPPT.
        foreach ($matches as $match) {
            $diagnosis = self::text($match['A'] ?? '');
            $plan = self::text($match['P'] ?? '');
            if ($diagnosis !== '' || $plan !== '') {
                return [
                    'date' => $targetDate,
                    'diagnosis' => $diagnosis,
                    'plan' => $plan,
                ];
            }
        }

        return [
            'date' => $targetDate,
            'diagnosis' => '',
            'plan' => '',
        ];
    }

    private static function rowToArray($row)
    {
        if (is_array($row)) {
            return $row;
        }

        if ($row instanceof \ArrayAccess) {
            $result = [];
            foreach (['A', 'P', 'tgl', 'created_at'] as $field) {
                if (isset($row[$field])) {
                    $result[$field] = $row[$field];
                }
            }

            return $result;
        }

        if (is_object($row)) {
            return get_object_vars($row);
        }

        return [];
    }

    private static function text($value)
    {
        if (is_string($value) || is_numeric($value)) {
            return trim((string) $value);
        }

        if (is_array($value) && isset($value['label']) && is_scalar($value['label'])) {
            return trim((string) $value['label']);
        }

        return '';
    }

    private static function timestamp($value)
    {
        $date = self::toDateTime($value);

        return $date ? $date->getTimestamp() : 0;
    }

    private static function toDateTime($value)
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        if (is_object($value) && method_exists($value, 'toDateTime')) {
            try {
                $value = $value->toDateTime();
            } catch (Throwable $exception) {
                return null;
            }
        }

        try {
            if ($value instanceof DateTimeInterface) {
                return new DateTimeImmutable($value->format('Y-m-d H:i:s.uP'));
            }

            if (!is_scalar($value)) {
                return null;
            }

            $value = trim((string) $value);
            if ($value === '' || strcasecmp($value, 'Invalid date') === 0) {
                return null;
            }

            return new DateTimeImmutable($value, new DateTimeZone(self::LOCAL_TIMEZONE));
        } catch (Throwable $exception) {
            return null;
        }
    }
}
