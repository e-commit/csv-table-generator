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

namespace Ecommit\CsvTableGenerator;

/**
 * Writes the lines of a CSV: into files (Csv) or into a stream (CsvStream).
 */
interface CsvWriterInterface
{
    /**
     * Adds a line.
     *
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $data
     */
    public function write(array $data): void;

    /**
     * Gets the number of lines written (headers excluded).
     */
    public function getTotalLines(): int;
}
