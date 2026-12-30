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
* **eol** (string): EOL (End Of Line) characters: `Csv::EOL_LF` (`\n`) or `Csv::EOL_CRLF` (`\r\n`). **Default: `Csv::EOL_LF`**
* **escape** (string): Escape character (one single-byte character), or an empty string to disable it. With an empty
  string, the file complies with RFC 4180: an enclosure character is only escaped by doubling it.
  **Default: `''` (empty string)**.
* **add_utf8_bom** (bool): Add a UTF-8 BOM at the beginning of each file. **Default: `false`**
* **date_format** (string): Format of the dates (`\DateTimeInterface` objects), see
  [DateTimeInterface::format()](https://www.php.net/manual/en/datetime.format.php). The date is written in its own
  time zone (no conversion). **Default: `Y-m-d H:i:s`**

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
  while the current file is still open, or `getOption()` is called from `configureOptions()` or with an unknown option.

Invalid options throw the exceptions of the Symfony OptionsResolver component (for example
`Symfony\Component\OptionsResolver\Exception\InvalidOptionsException`).

## License ##

This library is under the MIT license. See the complete license in the *LICENSE* file.
