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

namespace Ecommit\CsvTableGenerator\Exception;

/**
 * The library is misused: the calling code must be fixed.
 */
class LogicException extends \LogicException implements ExceptionInterface
{
}
