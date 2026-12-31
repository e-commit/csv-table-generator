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

use Ecommit\CsvTableGenerator\Exception\InvalidArgumentException;
use Ecommit\CsvTableGenerator\Exception\LogicException;
use Ecommit\CsvTableGenerator\Exception\RuntimeException;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @phpstan-type Options array{
 *     header?: ?array<?string>,
 *     max_lines?: ?int,
 *     delimiter?: string,
 *     enclosure?: string,
 *     eol?: Eol|self::EOL_*,
 *     escape?: string,
 *     add_utf8_bom?: bool,
 *     date_format?: string,
 *     escape_formulas?: bool,
 *     use_header_keys?: bool,
 *     ...
 * }
 * @phpstan-type ResolvedOptions array{
 *     header: ?array<?string>,
 *     max_lines: ?int,
 *     delimiter: string,
 *     enclosure: string,
 *     eol: Eol,
 *     escape: string,
 *     add_utf8_bom: bool,
 *     date_format: string,
 *     escape_formulas: bool,
 *     use_header_keys: bool,
 *     ...
 * }
 */
class Csv
{
    /**
     * @deprecated since 2.2, use Eol::Lf instead
     */
    public const EOL_LF = 'LF';

    /**
     * @deprecated since 2.2, use Eol::CrLf instead
     */
    public const EOL_CRLF = 'CR+LF';

    /**
     * Characters that start a formula in a spreadsheet (CSV injection) :
     * =, +, -, @, tab, carriage return, line feed, NUL byte, and the full-width variants of =, +, - and @.
     */
    private const FORMULAS_START_PATTERN = '/^(?:[=+\-@\t\r\n\0]|\xEF\xBC[\x9D\x8B\x8D\xA0])/';

    /**
     * @var resource|closed-resource|false|null
     */
    protected mixed $handle = null;

    protected string $pathDir;
    protected string $filename;
    protected string $currentPathname;

    /**
     * @var array<?string>|null
     */
    protected ?array $header;

    protected ?int $maxLines;
    protected string $delimiter;
    protected string $enclosure;
    /**
     * "LF" or "CR+LF": value of the Eol enum.
     *
     * @legacy 2.x: a string and not an Eol, for the child classes that read or change it (Eol in 3.0)
     */
    protected string $eol;
    protected string $escape;
    protected int $fileNumber = 0;
    protected int $lines = 0;
    protected int $totalLines = 0;
    protected bool $addUtf8Bom = false;

    /**
     * Resolved options, including the options of the child classes (null before the resolution).
     *
     * @var array<string, mixed>|null
     */
    private ?array $resolvedOptions = null;

    /**
     * @var list<string>
     */
    private array $pathnames = [];

    private string $dateFormat;
    private bool $escapeFormulas;
    private bool $useHeaderKeys;

    /**
     * Constructor.
     *
     * @param string  $pathDir  Path folder
     * @param string  $filename Filename (without path folder and extension)
     * @param Options $options  See README.md
     */
    public function __construct(string $pathDir, string $filename, array $options = [])
    {
        $resolver = new OptionsResolver();
        $resolver->setDefaults([
            'header' => null,
            'max_lines' => null,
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
        $resolver->setAllowedTypes('max_lines', ['null', 'int']);
        // @legacy 2.x: max_lines lower than 1
        $resolver->setDeprecated(
            'max_lines',
            'e-commit/csv-table-generator',
            '2.2',
            static fn (\Symfony\Component\OptionsResolver\Options $options, ?int $value): string => (null !== $value && $value < 1) ? 'Passing a value lower than 1 to the "max_lines" option is deprecated, pass null for no limit.' : ''
        );
        $resolver->setAllowedTypes('delimiter', 'string');
        $resolver->setAllowedTypes('enclosure', 'string');
        // @legacy 2.x: a value of the Eol enum ("LF" or "CR+LF", the values of the deprecated EOL_* constants)
        $resolver->setAllowedValues('eol', static fn (mixed $value): bool => $value instanceof Eol || (\is_string($value) && null !== Eol::tryFrom($value)));
        $resolver->setInfo('eol', \sprintf('It must be a case of the %s enum', Eol::class));
        $resolver->setDeprecated(
            'eol',
            'e-commit/csv-table-generator',
            '2.2',
            static fn (\Symfony\Component\OptionsResolver\Options $options, Eol|string $value): string => \is_string($value) ? \sprintf('Passing "%s" to the "eol" option is deprecated, pass %s::%s instead.', $value, Eol::class, Eol::from($value)->name) : ''
        );
        $resolver->setNormalizer('eol', static fn (\Symfony\Component\OptionsResolver\Options $options, Eol|string $value): Eol => \is_string($value) ? Eol::from($value) : $value);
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
        $this->configureOptions($resolver);
        /** @var ResolvedOptions $options */
        $options = $resolver->resolve($options);
        $this->resolvedOptions = $options;
        if ($options['escape_formulas'] && '' !== $options['escape']) {
            // With an escape character, the value a\",=1+2 is written "a\",=1+2": a spreadsheet reads two cells (a\ and =1+2")
            throw new InvalidOptionsException('The "escape_formulas" option requires an empty "escape" option: otherwise, a value can start a new cell in a spreadsheet and bypass the escaping.');
        }
        if ($options['use_header_keys'] && (null === $options['header'] || [] === $options['header'])) {
            throw new InvalidOptionsException('The "use_header_keys" option requires a non-empty "header" option.');
        }

        // Test folder
        $realPath = realpath($pathDir);
        if (false === $realPath || !is_writable($realPath)) {
            throw new RuntimeException(\sprintf('Folder %s does not exist or is not writable', $pathDir));
        }

        // @legacy 2.x: file name that is empty or contains a directory separator
        if ('' === $filename || str_contains($filename, '/') || str_contains($filename, '\\')) {
            trigger_deprecation('e-commit/csv-table-generator', '2.2', 'Passing a file name that is empty or contains "/" or "\\" is deprecated, put the folders in the $pathDir argument.');
        }

        $this->pathDir = $realPath;
        $this->filename = $filename;
        $this->header = $options['header'];
        // @legacy 2.x: max_lines lower than 1 means no limit (0 because of empty(), a negative value because it is never
        // equal to the number of lines)
        if (empty($options['max_lines'])) {
            $this->maxLines = null;
        } else {
            $this->maxLines = (int) $options['max_lines'];
        }
        $this->delimiter = $options['delimiter'];
        $this->enclosure = $options['enclosure'];
        // @legacy 2.x: the child classes read "LF" or "CR+LF" in $this->eol
        $this->eol = $options['eol']->value;
        $this->escape = $options['escape'];

        $this->addUtf8Bom = $options['add_utf8_bom'];
        $this->dateFormat = $options['date_format'];
        $this->escapeFormulas = $options['escape_formulas'];
        $this->useHeaderKeys = $options['use_header_keys'];

        $this->open();
    }

    /**
     * Open CSV file.
     */
    protected function open(): void
    {
        if (\is_resource($this->handle)) {
            throw new LogicException(\sprintf('The file %s is already open', $this->filename));
        }
        ++$this->fileNumber;
        $this->lines = 0;
        $filename = $this->filename;
        if ($this->fileNumber > 1) {
            $filename .= '-'.$this->fileNumber;
        }
        $this->currentPathname = $this->pathDir.'/'.$filename.'.csv';
        $this->handle = fopen($this->currentPathname, 'wb'); // Binary is forced. EOL = "\n"
        if (false === $this->handle) {
            throw new RuntimeException(\sprintf('Error during the opening of the %s file', $this->currentPathname));
        }
        $this->pathnames[] = $this->currentPathname;
        if ($this->addUtf8Bom) {
            if (false === fwrite($this->handle, \chr(0xEF).\chr(0xBB).\chr(0xBF))) {
                throw new RuntimeException(\sprintf('Error during the UTF8-BOM writing in %s file', $this->currentPathname));
            }
        }
        if (null !== $this->header && \count($this->header) > 0) {
            $this->write($this->header);
            $this->lines = 0;
            --$this->totalLines;
        }
    }

    /**
     * Close CSV file.
     */
    public function close(): void
    {
        if (\is_resource($this->handle)) {
            fclose($this->handle);
            $this->handle = null;
        }
    }

    /**
     * Create new CSV file.
     */
    protected function newFile(): void
    {
        $this->close();
        $this->open();
    }

    /**
     * Add line in CSV file.
     *
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $data
     */
    public function write(array $data): void
    {
        // Before the new file: a refused line does not create a file
        if ($this->useHeaderKeys) {
            $data = $this->orderByHeaderKeys($data);
        }

        // New file (not after close(): the exception below must be thrown)
        if (null !== $this->maxLines && $this->maxLines == $this->lines && \is_resource($this->handle)) {
            $this->newFile();
        }

        // Write (@legacy 2.x: $this->eol is used, because a child class can change it. Any other value means LF, as in 2.1)
        $eol = (Eol::tryFrom($this->eol) ?? Eol::Lf)->characters();
        if (!\is_resource($this->handle)) {
            throw new LogicException(\sprintf('Handle does not exist. File %s', $this->filename));
        }
        $result = fputcsv($this->handle, $this->convertValues($data), $this->delimiter, $this->enclosure, $this->escape, $eol);
        if (false === $result) {
            throw new RuntimeException(\sprintf('Error during the writing in %s file', $this->currentPathname));
        }

        ++$this->lines;
        ++$this->totalLines;
    }

    /**
     * Orders the values like the keys of the header. A key missing from the line gives an empty cell.
     *
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $data
     *
     * @throws InvalidArgumentException If the line has a key that is not in the header
     *
     * @return list<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null>
     */
    private function orderByHeaderKeys(array $data): array
    {
        $header = $this->header ?? [];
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

    public function getTotalLines(): int
    {
        return $this->totalLines;
    }

    /**
     * Gets the path to the current file.
     */
    public function getCurrentPathname(): ?string
    {
        return $this->currentPathname;
    }

    /**
     * Gets the paths of all the generated files, in the order of creation (current file included).
     *
     * @return list<string>
     */
    public function getPathnames(): array
    {
        return $this->pathnames;
    }

    /**
     * Gets the resolved value of an option. A child class can read its own options (see configureOptions()).
     *
     * @throws LogicException If the options are not resolved yet (for example, in configureOptions()) or if the option
     *                        does not exist
     */
    protected function getOption(string $name): mixed
    {
        if (null === $this->resolvedOptions) {
            throw new LogicException('The options are not resolved yet: getOption() cannot be called from configureOptions()');
        }
        if (!\array_key_exists($name, $this->resolvedOptions)) {
            $names = array_keys($this->resolvedOptions);
            sort($names);

            throw new LogicException(\sprintf('The option "%s" does not exist. Defined options are: "%s"', $name, implode('", "', $names)));
        }

        return $this->resolvedOptions[$name];
    }

    /**
     * Child classes can add their own options. Their values are read with getOption().
     */
    protected function configureOptions(OptionsResolver $resolver): void
    {
    }
}
