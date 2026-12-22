# Cicada DB

Write SQL and pass a PHP object or an array. Cicada DB binds named parameters and maps rows to constructor arguments.

Cicada DB is an optional extension for [Cicada](https://grobmeier.solutions/cicada/). You can use it in any PHP 8.4 or 8.5 project with PDO and the SQLite, MySQL or PostgreSQL driver.

## Try it with SQLite

Save [CicadaSql.php](CicadaSql.php) beside a file named `books.php`. Copy the example into `books.php` and run `php books.php`.

```php
<?php
use Cicada\Sql;

require __DIR__ . '/CicadaSql.php';

final readonly class Book
{
    public function __construct(public string $isbn, public string $title) {}
}

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE books (isbn TEXT PRIMARY KEY, title TEXT)');
$db = new Sql($pdo);
$book = new Book('123456', 'The Trial');

$db->execute('INSERT INTO books VALUES (:isbn, :title)', $book);
$found = $db->one('SELECT title, isbn FROM books WHERE isbn = :isbn', Book::class, $book);
$books = $db->all('SELECT isbn, title FROM books ORDER BY title', Book::class);
$deleted = $db->execute('DELETE FROM books WHERE isbn = :isbn', ['isbn' => $book->isbn]);
echo $found->title, PHP_EOL;
```

## Three operations

- `execute()` returns the affected row count. Write the conflict clause in your SQL for an upsert.
- `one()` returns an object or `null`. It throws `UnexpectedValueException` if a second row exists.
- `all()` returns a list in query order. It returns an empty list for zero rows.

Use one SQL statement per call. Give each value a unique named placeholder such as `:isbn`.
Use ASCII letters, digits and underscores. Start each name with a letter or underscore.
Pass public properties or array keys without the colon. The mapper ignores unused fields.
Missing values and unsupported types cause an `InvalidArgumentException`.
Use strings, integers, booleans or explicit nulls. Keep table and column names in trusted SQL.

Give each result column a distinct name that matches a constructor parameter. Use SQL aliases when names differ.
PHP applies constructor defaults and strict argument types. Keep PDO in exception mode.
Use the same PDO connection for transactions and generated IDs.

The mapper recognises named parameters in the default SQL modes. Use one name per occurrence.
Use `??` for the PostgreSQL JSON question mark operator in PDO statements.
PDO also parses placeholders. On PHP 8.4.29, PDO PostgreSQL rejected a query that combined a tagged dollar string,
comments, a cast and `??`. Bind the string as a parameter if PDO reports an invalid parameter number.
Avoid nested comments and MySQL executable comments. The mapper does not evaluate SQL inside comments.
PDO determines the returned types and row counts. A MySQL upsert can report two affected rows for one update.

## Run the tests

Run `php tests/sql.php` for SQLite. Use Docker Compose for the complete suite.

```sh
sh tests/sql/run.sh
PHP_VERSION=8.5 sh tests/sql/run.sh
```

The SQL suite requires Docker Compose. It runs SQLite, MySQL 8.4 and PostgreSQL 17 on an internal network.
It publishes no ports. Set `CICADA_SQL_SUBNET` to an unused subnet if the default overlaps another network.
The default is PHP 8.4.

The suite compares direct PDO and the standalone mapper in one transaction per driver.
Both paths prepare each statement and construct the same objects.
After 20 warm-up calls per path, seven rounds alternate the order of the two paths.
The output shows the median time per call in microseconds. Timing differences do not determine test success.

## Licence

[Apache License 2.0](LICENSE)
