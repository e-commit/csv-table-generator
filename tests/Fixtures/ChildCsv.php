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

namespace Ecommit\CsvTableGenerator\Tests\Fixtures;

use Ecommit\CsvTableGenerator\Csv;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Child class with its own option: "currency".
 */
class ChildCsv extends Csv
{
    public ?string $currencyInOpen = null;

    public function writePrice(float $price): void
    {
        $this->write([$price, $this->getCurrency()]);
    }

    public function readOption(string $name): mixed
    {
        return $this->getOption($name);
    }

    public function readEolProperty(): string
    {
        return $this->eol;
    }

    protected function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('currency', 'EUR');
        $resolver->setAllowedTypes('currency', 'string');
    }

    protected function open(): void
    {
        // The options are already resolved when the first file is opened
        $this->currencyInOpen = $this->getCurrency();
        parent::open();
    }

    private function getCurrency(): string
    {
        $currency = $this->getOption('currency');
        \assert(\is_string($currency));

        return $currency;
    }
}
