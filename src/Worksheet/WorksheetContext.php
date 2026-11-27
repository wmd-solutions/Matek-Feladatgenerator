<?php

declare(strict_types=1);

/**
 * Fájl: src/Worksheet/WorksheetContext.php
 * Funkció: Szigorúan típusos, readonly paraméter-konténer a feladatlapok generálásához.
 *          Kezeli a közös beállításokat (számkör, oldalszám, nehezített, szuper könnyű)
 *          és biztonságos, validált elérést nyújt az egyedi űrlapmezőkhöz.
 */

namespace App\Worksheet;

final readonly class WorksheetContext
{
    /**
     * @param array<string, mixed> $rawParams
     */
    public function __construct(
        public int $szamkor,
        public int $oldalak,
        public bool $nehezebb,
        public bool $szuperKonnyu,
        public bool $isInitialLoad,
        private array $rawParams = [],
    ) {
    }

    /**
     * Létrehozza a kontextust nyers kérés-adatokból (`$_POST`, `$_GET` vagy JSON body)
     * az adott feladatlap képességeihez igazítva.
     *
     * @param array<string, mixed> $input
     */
    public static function fromInput(
        array $input,
        bool $supportsHard,
        bool $supportsSuperEasy,
        bool $isInitialLoad = false,
    ): self {
        $szamkor = isset($input['szamkor']) ? (int) $input['szamkor'] : 100;
        $szamkor = max(10, min(100_000, $szamkor));

        $oldalak = isset($input['oldalak']) ? (int) $input['oldalak'] : 1;
        $oldalak = max(1, min(20, $oldalak));

        $rawHard = $input['nehezebb'] ?? false;
        $nehezebb = $supportsHard && self::toBool($rawHard);

        $rawEasy = $input['szuper_konnyu'] ?? false;
        $szuperKonnyu = $supportsSuperEasy && self::toBool($rawEasy);

        return new self(
            szamkor: $szamkor,
            oldalak: $oldalak,
            nehezebb: $nehezebb,
            szuperKonnyu: $szuperKonnyu,
            isInitialLoad: $isInitialLoad,
            rawParams: $input,
        );
    }

    public function intParam(string $key, int $default, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): int
    {
        if (!isset($this->rawParams[$key]) || !is_numeric($this->rawParams[$key])) {
            return $default;
        }
        $val = (int) $this->rawParams[$key];
        return max($min, min($max, $val));
    }

    /**
     * @param list<int>|null $allowedValues
     */
    public function enumIntParam(string $key, int $default, ?array $allowedValues = null): int
    {
        if (!isset($this->rawParams[$key]) || !is_numeric($this->rawParams[$key])) {
            return $default;
        }
        $val = (int) $this->rawParams[$key];
        if ($allowedValues !== null && !in_array($val, $allowedValues, true)) {
            return $default;
        }
        return $val;
    }

    /**
     * @param list<string>|null $allowedValues
     */
    public function stringParam(string $key, string $default = '', ?array $allowedValues = null, int $maxLength = 250): string
    {
        if (!isset($this->rawParams[$key]) || (!is_string($this->rawParams[$key]) && !is_numeric($this->rawParams[$key]))) {
            return $default;
        }
        $trimmed = trim((string) $this->rawParams[$key]);
        if (mb_strlen($trimmed) > $maxLength) {
            $trimmed = mb_substr($trimmed, 0, $maxLength);
        }
        if ($allowedValues !== null && !in_array($trimmed, $allowedValues, true)) {
            return $default;
        }
        return $trimmed;
    }

    public function boolParam(string $key, bool $default = false): bool
    {
        if (!array_key_exists($key, $this->rawParams)) {
            return $default;
        }
        return self::toBool($this->rawParams[$key]);
    }

    /**
     * @param list<string> $allowed
     * @param list<string> $default
     * @return list<string>
     */
    public function stringListParam(string $key, array $allowed, array $default = []): array
    {
        $raw = $this->rawParams[$key] ?? null;
        if (!is_array($raw)) {
            return $default;
        }

        $selected = [];
        foreach ($raw as $item) {
            $str = trim((string) $item);
            if (in_array($str, $allowed, true) && !in_array($str, $selected, true)) {
                $selected[] = $str;
            }
        }

        return $selected !== [] ? $selected : $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSerializableParams(): array
    {
        return array_merge($this->rawParams, [
            'szamkor'       => $this->szamkor,
            'oldalak'       => $this->oldalak,
            'nehezebb'      => $this->nehezebb,
            'szuper_konnyu' => $this->szuperKonnyu,
        ]);
    }

    private static function toBool(mixed $val): bool
    {
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val)) {
            return $val !== 0;
        }
        if (is_string($val)) {
            return in_array(strtolower(trim($val)), ['1', 'true', 'on', 'yes'], true);
        }
        return false;
    }
}