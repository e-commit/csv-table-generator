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
 * EOL (End Of Line).
 */
enum Eol: string
{
    case Lf = 'LF';
    case CrLf = 'CR+LF';

    /**
     * Gets the EOL characters: "\n" or "\r\n".
     */
    public function characters(): string
    {
        return match ($this) {
            self::Lf => "\n",
            self::CrLf => "\r\n",
        };
    }
}
