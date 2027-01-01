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

use Ecommit\CsvTableGenerator\Eol;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Options shared by Csv and CsvStream.
 *
 * @internal
 */
final class CommonOptions
{
    public static function configure(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'header' => null,
            'delimiter' => ',',
            'enclosure' => '"',
            'eol' => Eol::Lf,
            'escape' => '',
            'add_utf8_bom' => false,
            'date_format' => 'Y-m-d H:i:s',
            'escape_formulas' => false,
            'use_header_keys' => false,
        ]);
        $resolver->setAllowedTypes('header', ['null', 'array']);
        $resolver->setAllowedTypes('delimiter', 'string');
        $resolver->setAllowedTypes('enclosure', 'string');
        $resolver->setAllowedValues('eol', static fn (mixed $value): bool => $value instanceof Eol);
        $resolver->setInfo('eol', \sprintf('It must be a case of the %s enum', Eol::class));
        $resolver->setAllowedTypes('escape', 'string');
        $resolver->setAllowedTypes('add_utf8_bom', 'bool');
        $resolver->setAllowedTypes('date_format', 'string');
        $resolver->setAllowedTypes('escape_formulas', 'bool');
        $resolver->setAllowedTypes('use_header_keys', 'bool');
        // fputcsv() only accepts one byte (and an empty escape). $value[1] exists if there is more than one byte
        // (mb_strlen() would count "§" as one character)
        $resolver->setAllowedValues('delimiter', static fn (string $value): bool => '' !== $value && !isset($value[1]));
        $resolver->setInfo('delimiter', 'It must be exactly one single-byte character');
        $resolver->setAllowedValues('enclosure', static fn (string $value): bool => '' !== $value && !isset($value[1]));
        $resolver->setInfo('enclosure', 'It must be exactly one single-byte character');
        $resolver->setAllowedValues('escape', static fn (string $value): bool => !isset($value[1]));
        $resolver->setInfo('escape', 'It must be an empty string or one single-byte character');
    }

    /**
     * Checks the options that depend on each other, once they are resolved.
     *
     * @param array{header: ?array<?string>, escape: string, escape_formulas: bool, use_header_keys: bool, ...} $options
     *
     * @throws InvalidOptionsException
     */
    public static function validate(array $options): void
    {
        if ($options['escape_formulas'] && '' !== $options['escape']) {
            // With an escape character, the value a\",=1+2 is written "a\",=1+2": a spreadsheet reads two cells (a\ and =1+2")
            throw new InvalidOptionsException('The "escape_formulas" option requires an empty "escape" option: otherwise, a value can start a new cell in a spreadsheet and bypass the escaping.');
        }
        if ($options['use_header_keys'] && (null === $options['header'] || [] === $options['header'])) {
            throw new InvalidOptionsException('The "use_header_keys" option requires a non-empty "header" option.');
        }
    }
}
