# CSV Table Generator

Create a CSV file with PHP array.

![Tests](https://github.com/e-commit/csv-table-generator/actions/workflows/tests.yml/badge.svg)

## Installation ##

To install csv-table-generator with Composer just run:

```bash
$ composer require e-commit/csv-table-generator
```

> **_NOTE:_** Before version 2.1.0, this package was named `ecommit/csv-table-generator` (same code and PHP namespace):
> replace it with `e-commit/csv-table-generator` in your `composer.json`.



## Usage ##

```php
use Ecommit\CsvTableGenerator\Csv;

$csv = new Csv('/home/test', 'myfilename', [
    'header' => [
        'Column A',
        'Column B',
    ],
]);

$csv->write(['Hello', 'world']); // Add line
$csv->write(['Test1', 'Test2']); // Add line
$csv->close();
```

/home/test/myfilename.csv is generated:

```
"Column A","Column B"
Hello,world
Test1,Test2
```

If the file already exists, it is overwritten.

**Constructor arguments:**

* **string $pathDir**: Folder where the CSV file is generated. It must exist and be writable. **Required**
* **string $filename**: Filename (without folder and extension). **Required**
* **array $options**: Options. See below

**Available options:**

* **header** (null | array): Header line. If `null` or empty, no header is written. **Default: `null`**
* **max_lines** (null | int): Maximum number of lines (header excluded) per CSV file. If `null`, no limit.
  See [Split into several files](#split-into-several-files). **Default: `null`**
* **delimiter** (string): Field delimiter (exactly one single-byte character, so `§` is not allowed). **Default: `,`**
* **enclosure** (string): Field enclosure (exactly one single-byte character). **Default: `"`**
* **eol** (Eol): EOL (End Of Line): `Eol::Lf` (`\n`) or `Eol::CrLf` (`\r\n`), from `Ecommit\CsvTableGenerator\Eol`.
  The values of the enum are `LF` and `CR+LF` (not the characters): they can be stored, in a database for example. **Default: `Eol::Lf`**
* **escape** (string): Escape character (one single-byte character), or an empty string to disable it. With an empty
  string, the file complies with RFC 4180: an enclosure character is only escaped by doubling it.
  **Default: `''` (empty string)**.
* **add_utf8_bom** (bool): Add a UTF-8 BOM at the beginning of each file. **Default: `false`**
* **date_format** (string): Format of the dates (`\DateTimeInterface` objects), see
  [DateTimeInterface::format()](https://www.php.net/manual/en/datetime.format.php). The date is written in its own
  time zone (no conversion). **Default: `Y-m-d H:i:s`**
* **escape_formulas** (bool): Prefixes with `'` the values that begin with a formula character, to prevent CSV
  injection. See [Escape formulas](#escape-formulas). **Default: `false`**
* **use_header_keys** (bool): Writes the values of each line in the order of the keys of `header` (required, not
  empty). See [Columns by keys](#columns-by-keys). **Default: `false`**

An invalid option throws an exception in the constructor.

**Methods:**

* **write(array $data): void**: Adds a line. Each value can be a scalar, `null`, a `\Stringable` object, a
  `\DateTimeInterface` object (formatted with the `date_format` option) or an enum (value of a backed enum, name of a
  pure enum).
* **close(): void**: Closes the current file. Call it once all lines are written.
* **getTotalLines(): int**: Number of lines written in all files (headers excluded).
* **getCurrentPathname(): ?string**: Path of the current file.
* **getPathnames(): array**: Paths of all the generated files, in the order of creation (current file included).

## Split into several files ##

With the `max_lines` option, when the current file contains `max_lines` lines, the next line is written in a new file:
`myfilename.csv`, then `myfilename-2.csv`, `myfilename-3.csv`, etc. Each file begins with the UTF-8 BOM and the header
(if these options are used). A new file is created only when a line is written in it: there is no empty file.

Files are not deleted beforehand: if a previous generation created more files (for example `myfilename-2.csv`), they
are kept.

`getPathnames()` returns all the generated files, for example to zip them or to send them by email.

## Escape formulas ##

When a CSV file is opened in a spreadsheet (Excel, LibreOffice Calc…), a cell that begins with `=` is read as a
formula. If the file contains untrusted data (for example a name typed by a user), a formula can attack the computer
or send data to an attacker: this is [CSV Injection](https://owasp.org/www-community/attacks/CSV_Injection).

With the `escape_formulas` option, a value that begins with `=`, `+`, `-`, `@`, a tab, a carriage return, a line
feed, a NUL byte or a full-width `＝`, `＋`, `－`, `＠` is prefixed with `'`: the spreadsheet displays it as text. The
header is also escaped.

The price to pay: the data is modified. For example, `$csv->write(['-5'])` writes `'-5`, and the string
`+33 6 12 34 56 78` becomes `'+33 6 12 34 56 78`. Numbers (int and float) are not modified: `$csv->write([-5])`
writes `-5`. So use this option for files opened in a spreadsheet, not for files read by another program.

Limits:

* The `escape` option must be empty (default value), otherwise an exception is thrown: with an escape character, a
  value can start a new cell and bypass the escaping.
* Excel can remove the apostrophe when the file is saved: the formula is active again when the file is reopened.
* Only the beginning of each value is checked. If the spreadsheet splits the lines with another separator than the
  `delimiter` option (for example, a French Excel usually splits on `;`), a value such as `x;=1+1` can start a new
  cell with a formula. So use the separator of the spreadsheet that opens the file (for example
  `'delimiter' => ';'` for a French Excel).

## Columns by keys ##

With the `use_header_keys` option, the values of each line are written in the order of the keys of the header:

```php
$csv = new Csv('/home/test', 'myfilename', [
    'header' => [
        'id' => 'ID',
        'name' => 'Name',
        'email' => 'Email',
    ],
    'use_header_keys' => true,
]);

$csv->write(['name' => 'Bob', 'email' => 'bob@example.com', 'id' => 5]);
$csv->write(['id' => 6, 'name' => 'Alice']); // No email: empty cell
$csv->close();
```

/home/test/myfilename.csv is generated:

```
ID,Name,Email
5,Bob,bob@example.com
6,Alice,
```

A key that is not in the header (a typo, for example) throws an `InvalidArgumentException`, and the line is not
written. Without the option, the keys are ignored: the values are written in their order.

## Write into a stream ##

`CsvStream` writes a CSV into a stream instead of files: for example `php://output` to send it to the browser, or
`php://temp` to attach it to an email. It takes the same options as `Csv`, except `max_lines` (no split), and the
`eol` option only accepts the `Eol` enum.

```php
use Ecommit\CsvTableGenerator\CsvStream;

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="myfilename.csv"');

$csv = new CsvStream(fopen('php://output', 'wb'), [
    'header' => ['Column A', 'Column B'],
]);
$csv->write(['Hello', 'world']);
```

With the Symfony HttpFoundation component (used by Symfony and Laravel), write the lines inside the callback of a
`StreamedResponse`:

```php
use Ecommit\CsvTableGenerator\CsvStream;
use Symfony\Component\HttpFoundation\StreamedResponse;

$response = new StreamedResponse(function (): void {
    $csv = new CsvStream(fopen('php://output', 'wb'), [
        'header' => ['Column A', 'Column B'],
    ]);
    $csv->write(['Hello', 'world']);
});
$response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
$response->headers->set('Content-Disposition', 'attachment; filename="myfilename.csv"');
```

The stream belongs to the caller: `CsvStream` never closes it.

`Csv` and `CsvStream` implement `Ecommit\CsvTableGenerator\CsvWriterInterface` (`write()` and `getTotalLines()`): a
function can fill a CSV without knowing where it is written.

## Custom options ##

A child class can add its own options in `configureOptions()`, and read their values with `getOption()`:

```php
use Ecommit\CsvTableGenerator\Csv;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PriceCsv extends Csv
{
    public function writePrice(string $product, float $price): void
    {
        $this->write([$product, $price, $this->getOption('currency')]);
    }

    protected function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('currency', 'EUR');
        $resolver->setAllowedTypes('currency', 'string');
    }
}

$csv = new PriceCsv('/home/test', 'prices', ['currency' => 'USD']);
$csv->writePrice('Book', 12.5); // Book,12.5,USD
$csv->close();
```

`getOption()` also returns the options of `Csv` (for example `getOption('delimiter')`). It cannot be called from
`configureOptions()`, because the options are not resolved yet.

## Exceptions ##

The exceptions of the library implement `Ecommit\CsvTableGenerator\Exception\ExceptionInterface` and extend
`\Exception`:

* `Ecommit\CsvTableGenerator\Exception\RuntimeException`: the folder does not exist or is not writable, or the opening
  of a file, the writing of the UTF-8 BOM or the writing of a line fails.
* `Ecommit\CsvTableGenerator\Exception\LogicException`: a line is written after `close()`, a child class opens a file
  while the current file is still open, `getOption()` is called from `configureOptions()` or with an unknown option, or
  the stream of `CsvStream` is closed before a line is written.
* `Ecommit\CsvTableGenerator\Exception\InvalidArgumentException`: with the `use_header_keys` option, a line has a key
  that is not in the header, or the stream given to `CsvStream` is not open or not opened for writing.

Invalid options throw the exceptions of the Symfony OptionsResolver component (for example
`Symfony\Component\OptionsResolver\Exception\InvalidOptionsException`).

## License ##

This library is under the MIT license. See the complete license in the *LICENSE* file.
