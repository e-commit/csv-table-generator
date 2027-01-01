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
use Ecommit\CsvTableGenerator\CsvWriterInterface;
use Ecommit\CsvTableGenerator\Eol;
use Ecommit\CsvTableGenerator\Exception\ExceptionInterface;
use Ecommit\CsvTableGenerator\Exception\InvalidArgumentException;
use Ecommit\CsvTableGenerator\Exception\LogicException;
use Ecommit\CsvTableGenerator\Exception\RuntimeException;
use Ecommit\CsvTableGenerator\Tests\Fixtures\ChildCsv;
use Ecommit\CsvTableGenerator\Tests\Fixtures\IntBackedEnum;
use Ecommit\CsvTableGenerator\Tests\Fixtures\PureEnum;
use Ecommit\CsvTableGenerator\Tests\Fixtures\StringBackedEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @phpstan-import-type Options from Csv
 */
class CsvTest extends TestCase
{
    protected string $path;

    protected function setUp(): void
    {
        // Unique folder: no conflict between two runs at the same time
        $this->path = sys_get_temp_dir().'/csv-table-generator-'.bin2hex(random_bytes(4));
        mkdir($this->path);
    }

    protected function tearDown(): void
    {
        $this->deleteDir();
    }

    protected function deleteDir(): void
    {
        if (file_exists($this->path)) {
            $this->deleteFolder($this->path);
        }
    }

    /**
     * Deletes a folder and its content, hidden files and subfolders included.
     */
    protected function deleteFolder(string $folder): void
    {
        foreach (array_diff(scandir($folder) ?: [], ['.', '..']) as $name) {
            $pathname = $folder.'/'.$name;
            if (is_dir($pathname) && !is_link($pathname)) {
                $this->deleteFolder($pathname);
            } else {
                unlink($pathname);
            }
        }

        rmdir($folder);
    }

    public function testCsvWriterInterface(): void
    {
        $this->assertInstanceOf(CsvWriterInterface::class, $this->createCsv());
    }

    public function testWithDefaultOption(): void
    {
        $csv = $this->createCsv();
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['c"c', 'd\"d']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
            '"c""c","d\""d"',
        ]);
    }

    public function testWithHeaderOption(): void
    {
        $csv = $this->createCsv([
            'header' => ['col1', 'col2'],
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'col1,col2',
            '"a a",bb',
            'cc,dd',
        ]);
    }

    public function testWithMaxLinesOptionBigValue(): void
    {
        $csv = $this->createCsv([
            'max_lines' => 10,
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['ee', 'ff']);
        $csv->write(['gg', 'hh']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
            'ee,ff',
            'gg,hh',
        ]);
    }

    public function testWithMaxLinesOptionSmallValue(): void
    {
        $csv = $this->createCsv([
            'max_lines' => 3,
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['ee', 'ff']);
        $csv->write(['gg', 'hh']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
            'ee,ff',
        ]);
        $this->assertCsvFile('my-csv-2.csv', [
            'gg,hh',
        ]);
    }

    public function testWithMaxLinesOptionSmallValueAndHeader(): void
    {
        $csv = $this->createCsv([
            'max_lines' => 3,
            'header' => ['col1', 'col2'],
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['ee', 'ff']);
        $csv->write(['gg', 'hh']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'col1,col2',
            '"a a",bb',
            'cc,dd',
            'ee,ff',
        ]);
        $this->assertCsvFile('my-csv-2.csv', [
            'col1,col2',
            'gg,hh',
        ]);
    }

    #[DataProvider('getMaxLinesLowerThanOne')]
    #[IgnoreDeprecations]
    public function testWithMaxLinesOptionLowerThanOne(int $maxLines): void
    {
        $this->expectUserDeprecationMessage('Since e-commit/csv-table-generator 2.2: Passing a value lower than 1 to the "max_lines" option is deprecated, pass null for no limit.');

        $csv = $this->createCsv([
            'max_lines' => $maxLines,
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->close();

        // Same behavior as before: no limit
        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
        ]);
        $this->assertFileDoesNotExist($this->path.'/my-csv-2.csv');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function getMaxLinesLowerThanOne(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    #[DataProvider('getValidMaxLines')]
    public function testWithValidMaxLinesOptionWithoutDeprecation(?int $maxLines): void
    {
        $deprecations = $this->collectDeprecations(fn () => $this->createCsv([
            'max_lines' => $maxLines,
        ]));

        $this->assertSame([], $deprecations);
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function getValidMaxLines(): iterable
    {
        yield 'null' => [null];
        yield 'five' => [5];
    }

    public function testWithDelimiterOption(): void
    {
        $csv = $this->createCsv([
            'delimiter' => ';',
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"a a";bb',
            'cc;dd',
        ]);
    }

    public function testWithEnclosureOption(): void
    {
        $csv = $this->createCsv([
            'enclosure' => '#',
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '#a a#,bb',
            'cc,dd',
        ]);
    }

    #[DataProvider('getEols')]
    public function testWithEolOption(Eol $eol, bool $useCrlf): void
    {
        $deprecations = $this->collectDeprecations(function () use ($eol): void {
            $csv = $this->createCsv([
                'eol' => $eol,
            ]);
            $csv->write(['a a', 'bb']);
            $csv->write(['cc', 'dd']);
            $csv->close();
        });

        $this->assertSame([], $deprecations);
        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
        ], $useCrlf);
    }

    /**
     * @return iterable<string, array{Eol, bool}>
     */
    public static function getEols(): iterable
    {
        yield 'LF' => [Eol::Lf, false];
        yield 'CRLF' => [Eol::CrLf, true];
    }

    /**
     * @param 'LF'|'CR+LF' $eol
     */
    #[DataProvider('getDeprecatedEols')]
    #[IgnoreDeprecations]
    public function testWithDeprecatedEolOption(string $eol, string $expectedCase, bool $useCrlf): void
    {
        $this->expectUserDeprecationMessage(\sprintf('Since e-commit/csv-table-generator 2.2: Passing "%s" to the "eol" option is deprecated, pass Ecommit\CsvTableGenerator\Eol::%s instead.', $eol, $expectedCase));

        $csv = $this->createCsv([
            'eol' => $eol,
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->close();

        // Same file as before
        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
        ], $useCrlf);
    }

    /**
     * "LF" and "CR+LF" are the values of the deprecated Csv::EOL_LF and Csv::EOL_CRLF constants.
     *
     * @return iterable<string, array{'LF'|'CR+LF', string, bool}>
     */
    public static function getDeprecatedEols(): iterable
    {
        yield 'LF' => ['LF', 'Lf', false];
        yield 'CR+LF' => ['CR+LF', 'CrLf', true];
    }

    #[DataProvider('getInvalidEols')]
    public function testWithInvalidEolOption(mixed $eol, string $expectedMessage): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessage($expectedMessage);

        new Csv($this->path, 'my-csv', ['eol' => $eol]); // @phpstan-ignore argument.type
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function getInvalidEols(): iterable
    {
        $info = 'Info: It must be a case of the Ecommit\CsvTableGenerator\Eol enum.';

        yield 'unknown string' => ['CRLF', 'The option "eol" with value "CRLF" is invalid. '.$info];
        yield 'characters' => ["\n", "The option \"eol\" with value \"\n\" is invalid. ".$info];
        yield 'other enum' => [StringBackedEnum::Active, 'The option "eol" with value Ecommit\CsvTableGenerator\Tests\Fixtures\StringBackedEnum is invalid. '.$info];
    }

    /**
     * @param Options $options
     */
    #[DataProvider('getEolProperties')]
    #[IgnoreDeprecations]
    public function testEolInChildClass(array $options, Eol $expectedOption, string $expectedProperty): void
    {
        $csv = new ChildCsv($this->path, 'my-csv', $options);

        $this->assertSame($expectedOption, $csv->readOption('eol'), 'getOption() must always return the enum');
        $this->assertSame($expectedProperty, $csv->readEolProperty(), 'The property must keep its value of 2.1');
    }

    /**
     * @return iterable<string, array{Options, Eol, string}>
     */
    public static function getEolProperties(): iterable
    {
        yield 'default' => [[], Eol::Lf, 'LF'];
        yield 'Eol::Lf' => [['eol' => Eol::Lf], Eol::Lf, 'LF'];
        yield 'Eol::CrLf' => [['eol' => Eol::CrLf], Eol::CrLf, 'CR+LF'];
        yield 'deprecated LF' => [['eol' => 'LF'], Eol::Lf, 'LF'];
        yield 'deprecated CR+LF' => [['eol' => 'CR+LF'], Eol::CrLf, 'CR+LF'];
    }

    public function testEolChangedByChildClass(): void
    {
        $csv = new class($this->path, 'my-csv') extends Csv {
            protected function open(): void
            {
                $this->eol = 'CR+LF';
                parent::open();
            }
        };
        $csv->write(['a a', 'bb']);
        $csv->close();

        // As in 2.1, write() reads $this->eol
        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
        ], true);
    }

    public function testWithEscapeOption(): void
    {
        $csv = $this->createCsv([
            'escape' => '@',
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['c"c', 'd@"d']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
            '"c""c","d@"d"',
        ]);
    }

    public function testWithEmptyEscapeOption(): void
    {
        $csv = $this->createCsv([
            'escape' => '',
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['c"c', 'd\"d']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
            '"c""c","d\""d"',
        ]);
    }

    public function testWithAddUtf8BomOption(): void
    {
        $csv = $this->createCsv([
            'add_utf8_bom' => true,
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
        ], false, \chr(0xEF).\chr(0xBB).\chr(0xBF));
    }

    public function testWithScalarsAndNull(): void
    {
        $csv = $this->createCsv();
        $csv->write(['a', 1, 1.5, true, false, null]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'a,1,1.5,1,,',
        ]);
    }

    public function testWithDates(): void
    {
        $csv = $this->createCsv();
        $csv->write([
            new \DateTime('2026-12-30 14:05:00'),
            new \DateTimeImmutable('2026-12-30 14:05:00', new \DateTimeZone('Asia/Tokyo')), // No time zone conversion
        ]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"2026-12-30 14:05:00","2026-12-30 14:05:00"',
        ]);
    }

    public function testWithDateFormatOption(): void
    {
        $csv = $this->createCsv([
            'date_format' => 'd/m/Y H:i P',
        ]);
        $csv->write([
            new \DateTimeImmutable('2026-12-30 14:05:00', new \DateTimeZone('Asia/Tokyo')),
        ]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '"30/12/2026 14:05 +09:00"',
        ]);
    }

    public function testWithEnums(): void
    {
        $csv = $this->createCsv();
        $csv->write([StringBackedEnum::Active, IntBackedEnum::Two, PureEnum::Red]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'active,2,Red',
        ]);
    }

    public function testWithStringable(): void
    {
        $csv = $this->createCsv();
        $csv->write([
            new class implements \Stringable {
                public function __toString(): string
                {
                    return 'stringable';
                }
            },
        ]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'stringable',
        ]);
    }

    #[DataProvider('getFormulas')]
    public function testWithEscapeFormulasOption(string $value, string $expectedRow): void
    {
        $csv = $this->createCsv([
            'escape_formulas' => true,
        ]);
        $csv->write([$value]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            $expectedRow,
        ]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getFormulas(): iterable
    {
        yield 'equals' => ['=1+2', "'=1+2"];
        yield 'plus' => ['+1', "'+1"];
        yield 'minus' => ['-1', "'-1"];
        yield 'negative number in a string' => ['-5', "'-5"];
        yield 'at' => ['@SUM(A1)', "'@SUM(A1)"];
        yield 'tab' => ["\t=1", "\"'\t=1\""];
        yield 'carriage return' => ["\r=1", "\"'\r=1\""];
        yield 'line feed' => ["\n=1", "\"'\n=1\""];
        yield 'NUL byte' => ["\0=1", "'\0=1"];
        yield 'full-width equals' => ['＝1', "'＝1"];
        yield 'full-width plus' => ['＋1', "'＋1"];
        yield 'full-width minus' => ['－1', "'－1"];
        yield 'full-width at' => ['＠1', "'＠1"];
    }

    public function testWithEscapeFormulasOptionAndSafeValues(): void
    {
        $csv = $this->createCsv([
            'escape_formulas' => true,
        ]);
        $csv->write(['a=b', -5, -1.5, true, false, null, '']); // Numbers cannot contain a formula
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'a=b,-5,-1.5,1,,,',
        ]);
    }

    public function testWithEscapeFormulasOptionAndStringable(): void
    {
        $csv = $this->createCsv([
            'escape_formulas' => true,
        ]);
        $csv->write([
            new class implements \Stringable {
                public function __toString(): string
                {
                    return '=1+2';
                }
            },
        ]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            "'=1+2",
        ]);
    }

    public function testWithEscapeFormulasOptionAndHeader(): void
    {
        $csv = $this->createCsv([
            'escape_formulas' => true,
            'header' => ['=Total', 'Name'],
        ]);
        $csv->write(['=1+2', 'a']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            "'=Total,Name",
            "'=1+2,a",
        ]);
    }

    public function testWithoutEscapeFormulasOption(): void
    {
        $csv = $this->createCsv();
        $csv->write(['=1+2', '-5']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '=1+2,-5',
        ]);
    }

    public function testWithEscapeFormulasOptionAndEscapeCharacter(): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessage('The "escape_formulas" option requires an empty "escape" option: otherwise, a value can start a new cell in a spreadsheet and bypass the escaping.');

        $this->createCsv([
            'escape_formulas' => true,
            'escape' => '\\',
        ]);
    }

    public function testWithUseHeaderKeysOption(): void
    {
        $csv = $this->createCsv([
            'header' => ['id' => 'ID', 'name' => 'Name', 'email' => 'Email'],
            'use_header_keys' => true,
        ]);
        $csv->write(['name' => 'Bob', 'email' => 'bob@example.com', 'id' => 5]);
        $csv->write(['id' => 6, 'name' => 'Alice']); // Missing key: empty cell
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'ID,Name,Email',
            '5,Bob,bob@example.com',
            '6,Alice,',
        ]);
    }

    public function testWithUseHeaderKeysOptionAndListHeader(): void
    {
        $csv = $this->createCsv([
            'header' => ['ID', 'Name'],
            'use_header_keys' => true,
        ]);
        $csv->write([1 => 'Bob', 0 => 5]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'ID,Name',
            '5,Bob',
        ]);
    }

    public function testWithUseHeaderKeysOptionAndConvertedValues(): void
    {
        $csv = $this->createCsv([
            'header' => ['date' => 'Date', 'formula' => 'Formula'],
            'escape_formulas' => true,
            'use_header_keys' => true,
        ]);
        $csv->write(['formula' => '=1+1', 'date' => new \DateTimeImmutable('2026-12-31 10:00:00')]);
        $csv->close();

        // The values are converted and escaped after the ordering
        $this->assertCsvFile('my-csv.csv', [
            'Date,Formula',
            '"2026-12-31 10:00:00",\'=1+1',
        ]);
    }

    public function testWithUseHeaderKeysOptionAndUnknownKeys(): void
    {
        $csv = $this->createCsv([
            'header' => ['id' => 'ID', 'name' => 'Name'],
            'max_lines' => 1,
            'use_header_keys' => true,
        ]);
        $csv->write(['id' => 5, 'name' => 'Bob']);

        try {
            $csv->write(['id' => 6, 'nmae' => 'Alice', 'mail' => 'alice@example.com']);
            $this->fail('An exception must be thrown');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('The line has keys that are not in the header: "nmae", "mail". Keys of the header: "id", "name"', $exception->getMessage());
        }
        $csv->close();

        // The refused line does not create a new file
        $this->assertSame([$this->path.'/my-csv.csv'], $csv->getPathnames());
        $this->assertFileDoesNotExist($this->path.'/my-csv-2.csv');
        $this->assertSame(1, $csv->getTotalLines());
        $this->assertCsvFile('my-csv.csv', [
            'ID,Name',
            '5,Bob',
        ]);
    }

    public function testWithUseHeaderKeysOptionAndMaxLines(): void
    {
        $csv = $this->createCsv([
            'header' => ['id' => 'ID', 'name' => 'Name'],
            'max_lines' => 1,
            'use_header_keys' => true,
        ]);
        $csv->write(['name' => 'Bob', 'id' => 5]);
        $csv->write(['name' => 'Alice', 'id' => 6]);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'ID,Name',
            '5,Bob',
        ]);
        $this->assertCsvFile('my-csv-2.csv', [
            'ID,Name',
            '6,Alice',
        ]);
    }

    /**
     * @param array<?string>|null $header
     */
    #[DataProvider('getEmptyHeaders')]
    public function testWithUseHeaderKeysOptionWithoutHeader(?array $header): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessage('The "use_header_keys" option requires a non-empty "header" option.');

        $this->createCsv([
            'header' => $header,
            'use_header_keys' => true,
        ]);
    }

    /**
     * @return iterable<string, array{array<?string>|null}>
     */
    public static function getEmptyHeaders(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [[]];
    }

    public function testWithoutUseHeaderKeysOption(): void
    {
        $csv = $this->createCsv([
            'header' => ['id' => 'ID', 'name' => 'Name'],
        ]);
        $csv->write(['name' => 'Bob', 'id' => 5]);
        $csv->write(['foo' => 'Alice']);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            'ID,Name',
            'Bob,5',
            'Alice',
        ]);
    }

    /**
     * @param Options $options
     */
    #[DataProvider('getInvalidCharacterOptions')]
    public function testWithInvalidCharacterOption(array $options, string $expectedMessage): void
    {
        // The exception is thrown by the constructor, before any writing
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->createCsv($options);
    }

    /**
     * @return iterable<string, array{Options, string}>
     */
    public static function getInvalidCharacterOptions(): iterable
    {
        $oneCharacter = 'Info: It must be exactly one single-byte character.';
        $escape = 'Info: It must be an empty string or one single-byte character.';

        yield 'empty delimiter' => [['delimiter' => ''], 'The option "delimiter" with value "" is invalid. '.$oneCharacter];
        yield 'two delimiters' => [['delimiter' => ';;'], 'The option "delimiter" with value ";;" is invalid. '.$oneCharacter];
        yield 'multibyte delimiter' => [['delimiter' => '§'], 'The option "delimiter" with value "§" is invalid. '.$oneCharacter];
        yield 'empty enclosure' => [['enclosure' => ''], 'The option "enclosure" with value "" is invalid. '.$oneCharacter];
        yield 'two enclosures' => [['enclosure' => ';;'], 'The option "enclosure" with value ";;" is invalid. '.$oneCharacter];
        yield 'multibyte enclosure' => [['enclosure' => '§'], 'The option "enclosure" with value "§" is invalid. '.$oneCharacter];
        yield 'two escapes' => [['escape' => '@@'], 'The option "escape" with value "@@" is invalid. '.$escape];
        yield 'multibyte escape' => [['escape' => '§'], 'The option "escape" with value "§" is invalid. '.$escape];
    }

    #[DataProvider('getDeprecatedFilenames')]
    #[IgnoreDeprecations]
    public function testWithDeprecatedFilename(string $filename, string $expectedFilename): void
    {
        mkdir($this->path.'/a');

        $this->expectUserDeprecationMessage('Since e-commit/csv-table-generator 2.2: Passing a file name that is empty or contains "/" or "\\" is deprecated, put the folders in the $pathDir argument.');

        $csv = new Csv($this->path, $filename);
        $csv->write(['a a', 'bb']);
        $csv->close();

        // Same behavior as before
        $this->assertSame($this->path.'/'.$expectedFilename, $csv->getCurrentPathname());
        $this->assertCsvFile($expectedFilename, [
            '"a a",bb',
        ]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getDeprecatedFilenames(): iterable
    {
        yield 'empty' => ['', '.csv'];
        yield 'slash' => ['a/b', 'a/b.csv'];
        yield 'backslash' => ['a\\b', 'a\\b.csv']; // On Linux, the backslash is a character of the file name
    }

    public function testWithValidFilenameWithoutDeprecation(): void
    {
        $deprecations = $this->collectDeprecations(fn () => $this->createCsv());

        $this->assertSame([], $deprecations);
    }

    public function testWithFakePath(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Folder fake does not exist or is not writable');

        new Csv('fake', 'my-csv');
    }

    public function testWithWithClosedFile(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Handle does not exist. File my-csv');

        $csv = $this->createCsv();
        $csv->write(['a a', 'bb']);
        $csv->close();
        $csv->write(['cc', 'dd']);
    }

    public function testWithClosedFullFile(): void
    {
        $csv = $this->createCsv([
            'max_lines' => 2,
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->close();

        $exception = null;
        try {
            $csv->write(['ee', 'ff']);
        } catch (\Exception $exception) {
        }

        $this->assertInstanceOf(LogicException::class, $exception, 'An exception must be thrown');
        $this->assertSame('Handle does not exist. File my-csv', $exception->getMessage());
        $this->assertFileDoesNotExist($this->path.'/my-csv-2.csv');
        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
        ]);
    }

    public function testWithOpeningError(): void
    {
        mkdir($this->path.'/my-csv.csv'); // fopen() cannot open a folder

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Error during the opening of the '.$this->path.'/my-csv.csv file');

        $this->ignoreWarnings(fn () => $this->createCsv());
    }

    public function testWithOpeningErrorInSecondFile(): void
    {
        mkdir($this->path.'/my-csv-2.csv'); // fopen() cannot open a folder

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Error during the opening of the '.$this->path.'/my-csv-2.csv file');

        $csv = $this->createCsv([
            'max_lines' => 1,
        ]);
        $csv->write(['a a', 'bb']);
        $this->ignoreWarnings(static fn () => $csv->write(['cc', 'dd']));
    }

    public function testWithAlreadyOpenFile(): void
    {
        $csv = new class($this->path, 'my-csv') extends Csv {
            public function openAgain(): void
            {
                $this->open();
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The file my-csv is already open');

        $csv->openAgain();
    }

    public function testWithBomWritingError(): void
    {
        $this->linkToDevFull('my-csv.csv');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Error during the UTF8-BOM writing in '.$this->path.'/my-csv.csv file');

        $this->ignoreWarnings(fn () => $this->createCsv([
            'add_utf8_bom' => true,
        ]));
    }

    public function testWithWritingError(): void
    {
        $this->linkToDevFull('my-csv.csv');
        $csv = $this->createCsv();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Error during the writing in '.$this->path.'/my-csv.csv file');

        $this->ignoreWarnings(static fn () => $csv->write(['a a', 'bb']));
    }

    /**
     * @param class-string<\Throwable> $class
     */
    #[DataProvider('getExceptionClasses')]
    public function testExceptionClass(string $class): void
    {
        $exception = new $class('message');

        $this->assertInstanceOf(ExceptionInterface::class, $exception);
        $this->assertInstanceOf(\Exception::class, $exception);
    }

    /**
     * @return iterable<string, array{class-string<\Throwable>}>
     */
    public static function getExceptionClasses(): iterable
    {
        yield 'InvalidArgumentException' => [InvalidArgumentException::class];
        yield 'LogicException' => [LogicException::class];
        yield 'RuntimeException' => [RuntimeException::class];
    }

    public function testGetTotalLines(): void
    {
        $csv = $this->createCsv([
            'max_lines' => 3,
        ]);
        $this->assertSame(0, $csv->getTotalLines());

        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['ee', 'ff']);
        $this->assertSame(3, $csv->getTotalLines());

        $csv->write(['gg', 'hh']); // Second file
        $csv->write(['ii', 'jj']);
        $csv->close();
        $this->assertSame(5, $csv->getTotalLines());

        $this->assertCsvFile('my-csv.csv', [
            '"a a",bb',
            'cc,dd',
            'ee,ff',
        ]);
        $this->assertCsvFile('my-csv-2.csv', [
            'gg,hh',
            'ii,jj',
        ]);
    }

    public function testGetTotalLinesWithHeader(): void
    {
        $csv = $this->createCsv([
            'max_lines' => 3,
            'header' => ['col1', 'col2'],
        ]);
        $this->assertSame(0, $csv->getTotalLines());

        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['ee', 'ff']);
        $this->assertSame(3, $csv->getTotalLines());

        $csv->write(['gg', 'hh']); // Second file
        $csv->write(['ii', 'jj']);
        $csv->close();
        $this->assertSame(5, $csv->getTotalLines());

        $this->assertCsvFile('my-csv.csv', [
            'col1,col2',
            '"a a",bb',
            'cc,dd',
            'ee,ff',
        ]);
        $this->assertCsvFile('my-csv-2.csv', [
            'col1,col2',
            'gg,hh',
            'ii,jj',
        ]);
    }

    public function testGetCurrentPathname(): void
    {
        $csv = $this->createCsv([
            'max_lines' => 3,
        ]);
        $this->assertSame($this->path.'/my-csv.csv', $csv->getCurrentPathname());

        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $csv->write(['ee', 'ff']);
        $this->assertSame($this->path.'/my-csv.csv', $csv->getCurrentPathname());

        $csv->write(['gg', 'hh']); // Second file
        $csv->write(['ii', 'jj']);
        $this->assertSame($this->path.'/my-csv-2.csv', $csv->getCurrentPathname());

        $csv->close();
    }

    public function testGetPathnames(): void
    {
        $csv = $this->createCsv();
        $this->assertSame([$this->path.'/my-csv.csv'], $csv->getPathnames());

        $csv->write(['a a', 'bb']);
        $csv->close();
        $this->assertSame([$this->path.'/my-csv.csv'], $csv->getPathnames());
    }

    public function testGetPathnamesWithSeveralFiles(): void
    {
        $csv = $this->createCsv([
            'max_lines' => 2,
        ]);
        $csv->write(['a a', 'bb']);
        $csv->write(['cc', 'dd']);
        $this->assertSame([$this->path.'/my-csv.csv'], $csv->getPathnames(), 'The second file is created only when a line is written in it');

        $csv->write(['ee', 'ff']); // Second file
        $csv->write(['gg', 'hh']);
        $csv->write(['ii', 'jj']); // Third file
        $expectedPathnames = [
            $this->path.'/my-csv.csv',
            $this->path.'/my-csv-2.csv',
            $this->path.'/my-csv-3.csv',
        ];
        $this->assertSame($expectedPathnames, $csv->getPathnames());

        $csv->close();
        $this->assertSame($expectedPathnames, $csv->getPathnames());
    }

    public function testGetOptionInChildClass(): void
    {
        $csv = new ChildCsv($this->path, 'my-csv', [
            'header' => ['Price', 'Currency'],
            'currency' => 'USD',
        ]);
        $csv->writePrice(10.5);
        $csv->close();

        $this->assertSame('USD', $csv->currencyInOpen, 'The options must be readable in open()');
        $this->assertSame('USD', $csv->readOption('currency'));
        $this->assertSame(',', $csv->readOption('delimiter'), 'The options of Csv must be readable');
        $this->assertCsvFile('my-csv.csv', [
            'Price,Currency',
            '10.5,USD',
        ]);
    }

    public function testGetOptionInChildClassWithDefaultValue(): void
    {
        $csv = new ChildCsv($this->path, 'my-csv');
        $csv->writePrice(10.5);
        $csv->close();

        $this->assertCsvFile('my-csv.csv', [
            '10.5,EUR',
        ]);
    }

    public function testGetUnknownOption(): void
    {
        $csv = new ChildCsv($this->path, 'my-csv');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The option "foo" does not exist. Defined options are: "add_utf8_bom", "currency", "date_format", "delimiter", "enclosure", "eol", "escape", "escape_formulas", "header", "max_lines", "use_header_keys"');

        $csv->readOption('foo');
    }

    public function testGetOptionInConfigureOptions(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The options are not resolved yet: getOption() cannot be called from configureOptions()');

        new class($this->path, 'my-csv') extends Csv {
            protected function configureOptions(OptionsResolver $resolver): void
            {
                $this->getOption('delimiter');
            }
        };
    }

    /**
     * @param Options $options
     */
    protected function createCsv(array $options = []): Csv
    {
        return new Csv($this->path, 'my-csv', $options);
    }

    /**
     * @return list<string> Messages of the deprecations triggered by the callback
     */
    protected function collectDeprecations(callable $callback): array
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);
        try {
            $callback();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }

    /**
     * The file is opened, but every writing fails (no space left on device).
     */
    protected function linkToDevFull(string $filename): void
    {
        if (!is_writable('/dev/full')) {
            $this->markTestSkipped('/dev/full is not available');
        }

        symlink('/dev/full', $this->path.'/'.$filename);
    }

    /**
     * Calls the callback without the warning of fopen() and the notices of fwrite() and fputcsv().
     */
    protected function ignoreWarnings(callable $callback): void
    {
        set_error_handler(static fn (): bool => true, \E_WARNING | \E_NOTICE);
        try {
            $callback();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @param array<?scalar> $expectedRows
     */
    protected function assertCsvFile(string $filename, array $expectedRows, bool $useCrlf = false, string $beforeContent = ''): void
    {
        $this->assertFileExists($this->path.'/'.$filename, 'File not found');
        $content = file_get_contents($this->path.'/'.$filename);

        $endOfLine = ($useCrlf) ? "\r\n" : "\n";
        $expectedContent = $beforeContent.implode($endOfLine, $expectedRows).$endOfLine;

        $this->assertSame($expectedContent, $content, 'Content not same');
    }
}
