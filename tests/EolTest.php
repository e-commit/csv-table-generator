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

namespace Ecommit\CsvTableGenerator\Tests;

use Ecommit\CsvTableGenerator\Csv;
use Ecommit\CsvTableGenerator\Eol;
use PHPUnit\Framework\TestCase;

class EolTest extends TestCase
{
    public function testCharacters(): void
    {
        $this->assertSame("\n", Eol::Lf->characters());
        $this->assertSame("\r\n", Eol::CrLf->characters());
    }

    public function testValuesOfDeprecatedConstants(): void
    {
        // The values stored with the deprecated constants (in a database, for example) stay valid with Eol::from()
        $this->assertSame(Eol::Lf, Eol::from(Csv::EOL_LF)); // @phpstan-ignore classConstant.deprecated
        $this->assertSame(Eol::CrLf, Eol::from(Csv::EOL_CRLF)); // @phpstan-ignore classConstant.deprecated
    }
}
