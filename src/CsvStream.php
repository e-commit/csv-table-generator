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
use Ecommit\CsvTableGenerator\Internal\CommonOptions;
use Ecommit\CsvTableGenerator\Internal\LineFormatter;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Writes a CSV into a stream (php://output, php://temp…). The stream belongs to the caller: it is never closed.
 *
 * @phpstan-type Options array{
 *     header?: ?array<?string>,
 *     delimiter?: string,
 *     enclosure?: string,
 *     eol?: Eol,
 *     escape?: string,
 *     add_utf8_bom?: bool,
 *     date_format?: string,
 *     escape_formulas?: bool,
 *     use_header_keys?: bool,
 * }
 * @phpstan-type ResolvedOptions array{
 *     header: ?array<?string>,
 *     delimiter: string,
 *     enclosure: string,
 *     eol: Eol,
 *     escape: string,
 *     add_utf8_bom: bool,
 *     date_format: string,
 *     escape_formulas: bool,
 *     use_header_keys: bool,
 * }
 */
final class CsvStream implements CsvWriterInterface
{
    /**
     * @var resource|closed-resource
     */
    private mixed $stream;

    /**
     * @var array<?string>|null
     */
    private ?array $header;

    private string $delimiter;
    private string $enclosure;
    private Eol $eol;
    private string $escape;
    private LineFormatter $lineFormatter;
    private int $totalLines = 0;

    /**
     * Writes the UTF-8 BOM and the header (if any).
     *
     * @param resource $stream  Stream opened for writing. It is not closed by this class
     * @param Options  $options See README.md
     *
     * @throws InvalidArgumentException If the stream is not an open stream, or is not opened for writing
     * @throws RuntimeException         If the writing of the UTF-8 BOM or of the header fails
     */
    public function __construct(mixed $stream, array $options = [])
    {
        if (!\is_resource($stream) || 'stream' !== get_resource_type($stream)) {
            throw new InvalidArgumentException(\sprintf('The stream must be an open stream resource, %s given', get_debug_type($stream)));
        }
        $mode = stream_get_meta_data($stream)['mode'];
        if (false === strpbrk($mode, 'waxc+')) {
            throw new InvalidArgumentException(\sprintf('The stream must be opened for writing (mode "%s")', $mode));
        }

        $resolver = new OptionsResolver();
        CommonOptions::configure($resolver);
        /** @var ResolvedOptions $options */
        $options = $resolver->resolve($options);
        CommonOptions::validate($options);

        $this->stream = $stream;
        $this->header = $options['header'];
        $this->delimiter = $options['delimiter'];
        $this->enclosure = $options['enclosure'];
        $this->eol = $options['eol'];
        $this->escape = $options['escape'];
        $this->lineFormatter = new LineFormatter($options['date_format'], $options['escape_formulas'], $options['use_header_keys']);

        if ($options['add_utf8_bom'] && false === fwrite($this->stream, \chr(0xEF).\chr(0xBB).\chr(0xBF))) {
            throw new RuntimeException('Error during the UTF8-BOM writing in the stream');
        }
        if (null !== $this->header && [] !== $this->header) {
            $this->writeLine($this->header);
        }
    }

    /**
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $data
     *
     * @throws InvalidArgumentException If the line has a key that is not in the header ("use_header_keys" option)
     * @throws LogicException           If the stream has been closed
     * @throws RuntimeException         If the writing fails
     */
    public function write(array $data): void
    {
        $this->writeLine($data);
        ++$this->totalLines;
    }

    public function getTotalLines(): int
    {
        return $this->totalLines;
    }

    /**
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $data
     */
    private function writeLine(array $data): void
    {
        $values = $this->lineFormatter->format($data, $this->header);
        if (!\is_resource($this->stream)) {
            throw new LogicException('The stream has been closed: it must stay open until the end of the writing');
        }
        if (false === fputcsv($this->stream, $values, $this->delimiter, $this->enclosure, $this->escape, $this->eol->characters())) {
            throw new RuntimeException('Error during the writing in the stream');
        }
    }
}
