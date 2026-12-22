<?php
declare(strict_types=1);

use Cicada\Sql;

require dirname(__DIR__) . '/CicadaSql.php';

function check(bool $result): void
{
    if (!$result) {
        throw new RuntimeException('Check failed on line ' . debug_backtrace()[0]['line']);
    }
}

function rejects(string $exception, Closure $operation): void
{
    try {
        $operation();
    } catch (Throwable $error) {
        if ($error instanceof $exception) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException("Expected $exception");
}

final readonly class Listing
{
    public function __construct(public string $name, public ?string $city = 'Unknown') {}
}

require __DIR__ . '/sql/connection.php';
$db = new Sql($pdo);
$pdo->exec('CREATE TEMPORARY TABLE profiles (id INTEGER PRIMARY KEY, name TEXT, town TEXT, active BOOLEAN)');
$insert = 'INSERT INTO profiles VALUES (:id, :name, :town, :active)';
$read = 'SELECT town AS city, name FROM profiles ORDER BY id';
$profile = new class {
    public int $id = 1;
    public string $name = "O'Brien";
    public ?string $town = null;
    public bool $active = true;
    public array $extra = [];
    public string $uninitialised;
    private string $secret = 'hidden';
};

check($db->one($read, Listing::class) === null);
check($db->all($read, Listing::class) === []);
foreach (['missing', 'uninitialised', 'secret', 'extra'] as $field) {
    rejects(InvalidArgumentException::class, fn() => $db->execute("INSERT INTO profiles(name) VALUES (:$field)", $profile));
}
foreach (['?', '?1', '@name', '$name', ':name || :name', ':nameé'] as $expression) {
    rejects(InvalidArgumentException::class, fn() => $db->execute("INSERT INTO profiles(name) VALUES ($expression)", $profile));
}
check($db->all($read, Listing::class) === []);
check($db->execute($insert, $profile) === 1);
check($db->one($read, Listing::class) == new Listing($profile->name, null));
check((bool) $pdo->query('SELECT active FROM profiles')->fetchColumn() === true);
check($db->one('SELECT name FROM profiles WHERE id = :id', Listing::class, $profile) == new Listing($profile->name));
check($db->execute('UPDATE profiles SET active = :active WHERE id = :id', ['id' => 1, 'active' => false]) === 1);
check((bool) $pdo->query('SELECT active FROM profiles')->fetchColumn() === false);
$upsert = $insert . ($driver === 'mysql'
    ? ' AS incoming ON DUPLICATE KEY UPDATE town = incoming.town'
    : ' ON CONFLICT(id) DO UPDATE SET town = excluded.town');
check($db->execute($upsert, ['town' => 'Bonn'] + get_object_vars($profile)) === ($driver === 'mysql' ? 2 : 1));
$pdo->beginTransaction();
check($db->execute($upsert, ['id' => 2, 'name' => 'B'] + get_object_vars($profile)) === 1);
rejects(UnexpectedValueException::class, fn() => $db->one($read, Listing::class));
check($db->all($read, Listing::class) == [new Listing($profile->name, 'Bonn'), new Listing('B', null)]);
$pdo->rollBack();
check($db->one($read, Listing::class) == new Listing($profile->name, 'Bonn'));

$query = match ($driver) {
    'sqlite' => <<<'SQL'
        SELECT ':literal''s ?' AS name, :town AS city /* :ignored */
        FROM (SELECT 1 AS ":double", 2 AS [:bracket], 3 AS `:backtick`) -- :ignored
        SQL,
    'mysql' => <<<'SQL'
        SELECT ':literal\'s ?' AS name, :town AS city /* :ignored */
        FROM (SELECT 1 AS `:backtick`) AS t # :ignored
        SQL,
    'pgsql' => <<<'SQL'
        SELECT $tag$:literal's ?$tag$ AS name, :town::text AS city /* :ignored */
        WHERE true -- :ignored
        SQL,
};
check($db->one($query, Listing::class, ['town' => 'Bonn']) == new Listing(":literal's ?", 'Bonn'));
if ($driver === 'pgsql') {
    $json = <<<'SQL'
        SELECT :town::text AS name WHERE '{"a":1}'::jsonb ?? 'a'
        SQL;
    check($db->one($json, Listing::class, ['town' => 'Bonn']) == new Listing('Bonn'));
}
rejects(TypeError::class, fn() => $db->one('SELECT id AS name FROM profiles', Listing::class));
rejects(Error::class, fn() => $db->all('SELECT name, town FROM profiles', Listing::class));
rejects(PDOException::class, fn() => $db->execute($insert, $profile));
check($db->execute('DELETE FROM profiles WHERE id = :id', $profile) === 1);
check($db->execute('DELETE FROM profiles') === 0);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
rejects(InvalidArgumentException::class, fn() => $db->execute($insert, $profile));
echo "SQL mapper checks passed.\n";
