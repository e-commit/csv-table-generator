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

use Ecommit\CsvTableGenerator\CsvStream;
use Ecommit\CsvTableGenerator\CsvWriterInterface;
use Ecommit\CsvTableGenerator\Eol;
use Ecommit\CsvTableGenerator\Exception\InvalidArgumentException;
use Ecommit\CsvTableGenerator\Exception\LogicException;
use Ecommit\CsvTableGenerator\Exception\RuntimeException;
use Ecommit\CsvTableGenerator\Tests\Fixtures\StringBackedEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

/**
 * @phpstan-import-type Options from CsvStream
 */
class CsvStreamTest extends TestCase
{
    /**
     * @var resource|closed-resource
     */
    private mixed $stream;

    protected function setUp(): void
    {
        $stream = fopen('php://temp', 'w+b');
        $this->assertIsResource($stream);
        $this->stream = $stream;
    }

    protected function tearDown(): void
    {
        if (\is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    public function testWrite(): void
    {
        $csv = new CsvStream($this->stream);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', null, 5, 1.5, true]);

        $this->assertInstanceOf(CsvWriterInterface::class, $csv);
        $this->assertSame(2, $csv->getTotalLines());
        $this->assertStreamContent("\"a a\",bb\ncc,,5,1.5,1\n");
    }

    public function testStreamStaysOpen(): void
    {
        $csv = new CsvStream($this->stream);
        $csv->write(['a a', 'bb']);
        unset($csv);

        $this->assertSame('stream', get_resource_type($this->stream), 'The stream belongs to the caller: it must not be closed');
        $this->assertStreamContent("\"a a\",bb\n");
    }

    public function testWithOutputStream(): void
    {
        $this->expectOutputString("ID,Name\n5,Bob\n");

        $stream = fopen('php://output', 'wb');
        $this->assertIsResource($stream);
        $csv = new CsvStream($stream, [
            'header' => ['ID', 'Name'],
        ]);
        $csv->write([5, 'Bob']);
    }

    public function testWithHeaderOption(): void
    {
        $csv = new CsvStream($this->stream, [
            'header' => ['Column A', 'Column B'],
        ]);
        $csv->write(['a a', 'bb']);

        $this->assertSame(1, $csv->getTotalLines(), 'The header is not counted');
        $this->assertStreamContent("\"Column A\",\"Column B\"\n\"a a\",bb\n");
    }

    public function testWithHeaderOptionWithoutLine(): void
    {
        new CsvStream($this->stream, [
            'header' => ['Column A', 'Column B'],
        ]);

        $this->assertStreamContent("\"Column A\",\"Column B\"\n");
    }

    public function testWithAddUtf8BomOption(): void
    {
        $csv = new CsvStream($this->stream, [
            'header' => ['A', 'B'],
            'add_utf8_bom' => true,
        ]);
        $csv->write(['a', 'b']);

        $this->assertStreamContent("\xEF\xBB\xBFA,B\na,b\n");
    }

    /**
     * @param Options                                                     $options
     * @param array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null> $line
     */
    #[DataProvider('getOptions')]
    public function testWithOption(array $options, array $line, string $expectedContent): void
    {
        $csv = new CsvStream($this->stream, $options);
        $csv->write($line);

        $this->assertStreamContent($expectedContent);
    }

    /**
     * @return iterable<string, array{Options, array<scalar|\Stringable|\DateTimeInterface|\UnitEnum|null>, string}>
     */
    public static function getOptions(): iterable
    {
        yield 'delimiter' => [['delimiter' => ';'], ['a a', 'bb'], "\"a a\";bb\n"];
        yield 'enclosure' => [['enclosure' => '#'], ['a a', 'bb'], "#a a#,bb\n"];
        yield 'eol' => [['eol' => Eol::CrLf], ['a a', 'bb'], "\"a a\",bb\r\n"];
        yield 'escape' => [['escape' => '@'], ['c"c', 'd@"d'], "\"c\"\"c\",\"d@\"d\"\n"];
        yield 'dates' => [[], [new \DateTimeImmutable('2026-12-31 10:00:00')], "\"2026-12-31 10:00:00\"\n"];
        yield 'date_format' => [['date_format' => 'd/m/Y'], [new \DateTimeImmutable('2026-12-31 10:00:00')], "31/12/2026\n"];
        yield 'enums' => [[], [StringBackedEnum::Active], "active\n"];
        yield 'escape_formulas' => [['escape_formulas' => true], ['=1+1', -5, 'a'], "'=1+1,-5,a\n"];
        yield 'escape_formulas and header' => [['header' => ['=A'], 'escape_formulas' => true], ['b'], "'=A\nb\n"];
        yield 'use_header_keys' => [['header' => ['id' => 'ID', 'name' => 'Name', 'email' => 'Email'], 'use_header_keys' => true], ['name' => 'Bob', 'id' => 5], "ID,Name,Email\n5,Bob,\n"];
        yield 'keys ignored without use_header_keys' => [['header' => ['id' => 'ID', 'name' => 'Name']], ['name' => 'Bob', 'id' => 5], "ID,Name\nBob,5\n"];
    }

    public function testWithUseHeaderKeysOptionAndUnknownKeys(): void
    {
        $csv = new CsvStream($this->stream, [
            'header' => ['id' => 'ID', 'name' => 'Name'],
            'use_header_keys' => true,
        ]);

        try {
            $csv->write(['id' => 5, 'nmae' => 'Bob']);
            $this->fail('An exception must be thrown');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('The line has keys that are not in the header: "nmae". Keys of the header: "id", "name"', $exception->getMessage());
        }

        $this->assertSame(0, $csv->getTotalLines());
        $this->assertStreamContent("ID,Name\n");
    }

    /**
     * @param array<string, mixed>     $options
     * @param class-string<\Throwable> $expectedException
     */
    #[DataProvider('getInvalidOptions')]
    public function testWithInvalidOption(array $options, string $expectedException, string $expectedMessage): void
    {
        $this->expectException($expectedException);
        $this->expectExceptionMessage($expectedMessage);

        new CsvStream($this->stream, $options); // @phpstan-ignore argument.type
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<\Throwable>, string}>
     */
    public static function getInvalidOptions(): iterable
    {
        yield 'eol string' => [['eol' => 'LF'], InvalidOptionsException::class, 'The option "eol" with value "LF" is invalid. Info: It must be a case of the Ecommit\CsvTableGenerator\Eol enum.'];
        yield 'max_lines' => [['max_lines' => 10], UndefinedOptionsException::class, 'The option "max_lines" does not exist.'];
        yield 'two delimiters' => [['delimiter' => ';;'], InvalidOptionsException::class, 'The option "delimiter" with value ";;" is invalid. Info: It must be exactly one single-byte character.'];
        yield 'escape_formulas with escape' => [['escape_formulas' => true, 'escape' => '\\'], InvalidOptionsException::class, 'The "escape_formulas" option requires an empty "escape" option'];
        yield 'use_header_keys without header' => [['use_header_keys' => true], InvalidOptionsException::class, 'The "use_header_keys" option requires a non-empty "header" option.'];
    }

    /**
     * @param \Closure(): mixed $createStream
     */
    #[DataProvider('getInvalidStreams')]
    public function testWithInvalidStream(\Closure $createStream, string $expectedMessage): void
    {
        $stream = $createStream();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new CsvStream($stream); // @phpstan-ignore argument.type
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function getInvalidStreams(): iterable
    {
        yield 'string' => [static fn (): string => 'php://temp', 'The stream must be an open stream resource, string given'];
        yield 'closed stream' => [static function (): mixed {
            $stream = fopen('php://temp', 'w+b');
            \assert(false !== $stream);
            fclose($stream);

            return $stream;
        }, 'The stream must be an open stream resource, resource (closed) given'];
        yield 'other resource' => [static fn (): mixed => stream_context_create(), 'The stream must be an open stream resource, resource (stream-context) given'];
        yield 'read-only stream' => [static fn (): mixed => fopen(__FILE__, 'rb'), 'The stream must be opened for writing (mode "rb")'];
    }

    public function testWithStreamClosedBeforeWriting(): void
    {
        $csv = new CsvStream($this->stream);
        \assert(\is_resource($this->stream));
        fclose($this->stream);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The stream has been closed: it must stay open until the end of the writing');

        $csv->write(['a a', 'bb']);
    }

    /**
     * @param Options $options
     */
    #[DataProvider('getWritingErrors')]
    public function testWithWritingError(array $options, bool $errorInConstructor, string $expectedMessage): void
    {
        if (!is_writable('/dev/full')) {
            $this->markTestSkipped('/dev/full is not available');
        }
        $stream = fopen('/dev/full', 'wb'); // Every writing fails (no space left on device)
        $this->assertIsResource($stream);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($expectedMessage);

        try {
            $this->ignoreWarnings(static function () use ($stream, $options, $errorInConstructor): void {
                $csv = new CsvStream($stream, $options);
                if ($errorInConstructor) {
                    self::fail('The constructor must throw an exception');
                }
                $csv->write(['a a', 'bb']);
            });
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return iterable<string, array{Options, bool, string}>
     */
    public static function getWritingErrors(): iterable
    {
        yield 'line' => [[], false, 'Error during the writing in the stream'];
        yield 'header' => [['header' => ['A', 'B']], true, 'Error during the writing in the stream'];
        yield 'UTF-8 BOM' => [['add_utf8_bom' => true], true, 'Error during the UTF8-BOM writing in the stream'];
    }

    private function assertStreamContent(string $expectedContent): void
    {
        rewind($this->stream);
        $this->assertSame($expectedContent, stream_get_contents($this->stream));
    }

    /**
     * Calls the callback without the notices of fwrite() and fputcsv().
     */
    private function ignoreWarnings(callable $callback): void
    {
        set_error_handler(static fn (): bool => true, \E_WARNING | \E_NOTICE);
        try {
            $callback();
        } finally {
            restore_error_handler();
        }
    }
}
