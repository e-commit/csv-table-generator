# CSV Table Generator

Create a CSV file with PHP array.

![Tests](https://github.com/e-commit/csv-table-generator/workflows/Tests/badge.svg)

## Installation ##

To install csv-table-generator with Composer just run :

```bash
$ composer require e-commit/csv-table-generator
```

> **_NOTE:_** Before version 2.1.0, this package was named `ecommit/csv-table-generator` (same code and PHP namespace):
> replace it with `e-commit/csv-table-generator` in your `composer.json`.



## Usage ##

```php
use Ecommit\CsvTableGenerator\Csv;

$csv = new Csv('/home/test', 'myfilename', array(
    'header' => array(
        'Column A',
        'Column B',
    ),
));

$csv->write(array('Hello', 'world')); //Add line
$csv->write(array('Test1', 'Test2')); //Add line
$csv->close();
```

/home/test/myfilename.csv is generated :

```
"Column A","Column B"
Hello,world
Test1,Test2
```

**Constructor arguments :**

* **String $pathDir** : Path folder (when CSV file is generated) **Required**
* **String $filename** : Filename (without path folder and extension) **Required**
* **Array $options** : Options. See below

**Availabled options :**

* **header** (array) : Header array. If empty, no header. **Default: array()**
* **max_lines** (null | int) : Max lines per CSV file. If lines > max_lines, many files are generated. **Default: null**
* **delimiter** (string) : CSV delimiter. **Default: ,**
* **enclosure** (string) : CSV enclosure. **Default: "**
* **eol** (string - Csv::EOL_ constants) : EOF(End Of Line) character. See **Csv::EOL_** constants. **Default: Csv::EOL_LF**
* **escape** : CSV escape. **Default: \\**
* **add_utf8_bom** (bool) : Add or not UTF8 bom. **Default: false**

## License ##

This librairy is under the MIT license. See the complete license in *LICENSE* file.
