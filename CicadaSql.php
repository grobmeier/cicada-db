<?php
declare(strict_types=1);

namespace Cicada;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use UnexpectedValueException;

/** Bind named PDO parameters and pass result columns to constructors. */
final readonly class Sql
{
    private string $pattern;

    public function __construct(private PDO $pdo)
    {
        // Skip quoted text and comments before matching named parameters.
        $skip = match ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'sqlite' => <<<'SQL'
                '[^']*' | "[^"]*" | `[^`]*` | \[[^\]]*\] | --[^\n]*
                SQL,
            'mysql' => <<<'SQL'
                '(?:[^'\\]++|\\.)*' | "(?:[^"\\]++|\\.)*" | `[^`]*` | (?:--(?=\s)|\#)[^\n]*
                SQL,
            'pgsql' => <<<'SQL'
                \b[Ee]'(?:[^'\\]++|\\.)*' | '[^']*' | "[^"]*" | --[^\n]*
                | (\$(?:[a-zA-Z_]\w*)?\$).*?\1 | :: | \?\? | @> | <@
                SQL,
            default => throw new InvalidArgumentException('Use SQLite, MySQL or PostgreSQL.'),
        };
        $this->pattern = '~(?:' . $skip . <<<'REGEX'
             | /\*.*?(?:\*/|\z) ) (*SKIP)(*F)
             | :[a-zA-Z_][a-zA-Z_0-9]*+ (?! [\x80-\xff$] | \( )
             | [?:@$]
            ~sx
            REGEX;
    }

    /** Return the number of rows affected by a write. */
    public function execute(string $sql, array|object $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T|null
     * @throws UnexpectedValueException If the query returns more than one row.
     */
    public function one(string $sql, string $class, array|object $params = []): ?object
    {
        $statement = $this->run($sql, $params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        if ($statement->fetch(PDO::FETCH_ASSOC) !== false) {
            throw new UnexpectedValueException('Expected at most one row.');
        }
        return new $class(...$row);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return list<T>
     */
    public function all(string $sql, string $class, array|object $params = []): array
    {
        $statement = $this->run($sql, $params);
        $objects = [];
        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $objects[] = new $class(...$row);
        }
        return $objects;
    }

    private function run(string $sql, array|object $params): PDOStatement
    {
        if ($this->pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new InvalidArgumentException('Set PDO::ATTR_ERRMODE to PDO::ERRMODE_EXCEPTION.');
        }
        $values = is_array($params) ? $params : get_object_vars($params);
        $markers = $this->placeholders($sql);
        $statement = $this->pdo->prepare($sql);
        $bound = [];
        foreach ($markers as $marker) {
            $name = substr($marker, 1);
            if (isset($bound[$name])) {
                throw new InvalidArgumentException("Duplicate SQL parameter $marker.");
            }
            if (!array_key_exists($name, $values)) {
                throw new InvalidArgumentException("Missing SQL parameter $marker.");
            }
            $value = $values[$name];
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_bool($value) => PDO::PARAM_BOOL,
                is_int($value) => PDO::PARAM_INT,
                is_string($value) => PDO::PARAM_STR,
                default => throw new InvalidArgumentException("Unsupported value for $marker."),
            };
            $statement->bindValue($marker, $value, $type);
            $bound[$name] = true;
        }
        $statement->execute();
        return $statement;
    }

    /** @return list<string> */
    private function placeholders(string $sql): array
    {
        if (preg_match_all($this->pattern, $sql, $matches) === false) {
            throw new InvalidArgumentException('Cannot read SQL parameters.');
        }
        foreach ($matches[0] as $marker) {
            if (strlen($marker) === 1) {
                throw new InvalidArgumentException('Use named SQL parameters such as :id.');
            }
        }
        return $matches[0];
    }
}
