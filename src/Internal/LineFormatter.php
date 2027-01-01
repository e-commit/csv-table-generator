<?php

declare(strict_types=1);

/*
 * This file is part of the csv-table-generator package.
 *
 * (c) E-commit <contact@e-commit.fr>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Ecommit\CsvTableGenerator\Internal;

use Ecommit\CsvTableGenerator\Exception\InvalidArgumentException;

/**
 * Prepares the values of a line for fputcsv(). Shared by Csv and CsvStream.
 *
 * @internal
 */
final class LineFormatter
{
    /**
     * Characters that start a formula in a spreadsheet (CSV injection) :
     * =, +, -, @, tab, carriage return, line feed, NUL byte, and the full-width variants of =, +, - and @.
     */
    private const FORMULAS_START_PATTERN = '/^(?:[=+\-@\t\r\n\0]|\xEF\xBC[\x9D\x8B\x8D\xA0])/';

    public function __construct(
        private readonly string $dateFormat,
        private readonly bool $escapeFormulas,
        private readonly bool $useHeaderKeys,
    ) {
    }

    /**
     * Orders the values by the keys of the header (if the "use_header_keys" option is enabled), converts the values
     * that fputcsv() does not support (dates and enums), then escapes the formulas.
     *
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $data
     * @param array<?string>|null                                         $header
     *
     * @throws InvalidArgumentException If the line has a key that is not in the header
     *
     * @return array<scalar|\Stringable|null>
     */
    public function format(array $data, ?array $header): array
    {
        if ($this->useHeaderKeys) {
            $data = $this->orderByHeaderKeys($data, $header ?? []);
        }

        return $this->convertValues($data);
    }

    /**
     * Orders the values like the keys of the header. A key missing from the line gives an empty cell.
     *
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $data
     * @param array<?string>                                              $header
     *
     * @throws InvalidArgumentException If the line has a key that is not in the header
     *
     * @return list<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null>
     */
    private function orderByHeaderKeys(array $data, array $header): array
    {
        $unknownKeys = array_keys(array_diff_key($data, $header));
        if ([] !== $unknownKeys) {
            throw new InvalidArgumentException(\sprintf('The line has keys that are not in the header: "%s". Keys of the header: "%s"', implode('", "', $unknownKeys), implode('", "', array_keys($header))));
        }

        $values = [];
        foreach (array_keys($header) as $key) {
            $values[] = $data[$key] ?? null;
        }

        return $values;
    }

    /**
     * Converts the values that fputcsv() does not support (dates and enums), then escapes the formulas.
     *
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $data
     *
     * @return array<scalar|\Stringable|null>
     */
    private function convertValues(array $data): array
    {
        return array_map(function (mixed $value): mixed {
            $value = match (true) {
                $value instanceof \DateTimeInterface => $value->format($this->dateFormat), // In the time zone of the date
                $value instanceof \BackedEnum => $value->value,
                $value instanceof \UnitEnum => $value->name,
                default => $value,
            };

            // Numbers are not escaped: they cannot contain a formula
            if ($this->escapeFormulas && (\is_string($value) || $value instanceof \Stringable)) {
                return $this->escapeFormula((string) $value);
            }

            return $value;
        }, $data);
    }

    /**
     * Prevents CSV injection: a spreadsheet reads a value that begins with an apostrophe as text.
     */
    private function escapeFormula(string $value): string
    {
        return 1 === preg_match(self::FORMULAS_START_PATTERN, $value) ? "'".$value : $value;
    }
}
