<?php
declare(strict_types=1);

use Cicada\Sql;

require dirname(__DIR__, 2) . '/CicadaSql.php';
require __DIR__ . '/connection.php';

final readonly class Item
{
    public function __construct(public int $id, public string $name) {}
}

function compare(string $label, Closure $direct, Closure $mapper, int $iterations): void
{
    $methods = [$direct, $mapper];
    for ($i = 0; $i < 20; ++$i) {
        if ($direct() != $mapper()) {
            throw new RuntimeException("Different results for $label");
        }
    }
    $samples = [[], []];
    for ($round = 0; $round < 7; ++$round) {
        foreach ($round % 2 ? [1, 0] : [0, 1] as $index) {
            $call = $methods[$index];
            $start = hrtime(true);
            for ($i = 0; $i < $iterations; ++$i) {
                $call();
            }
            $samples[$index][] = (hrtime(true) - $start) / $iterations / 1000;
        }
    }
    sort($samples[0]);
    sort($samples[1]);
    printf("%s (%d calls/round): PDO %.2f us, Sql %.2f us\n", $label, $iterations, $samples[0][3], $samples[1][3]);
}

$db = new Sql($pdo);
$pdo->exec('CREATE TEMPORARY TABLE items (id INTEGER PRIMARY KEY, name TEXT, hits INTEGER)');
$pdo->beginTransaction();
for ($i = 1; $i <= 50; ++$i) {
    $db->execute('INSERT INTO items VALUES (:id, :name, 0)', new Item($i, "Item $i"));
}
$item = new Item(25, 'Item 25');
$update = 'UPDATE items SET hits = hits + 1 WHERE id = :id';
$select = 'SELECT id, name FROM items WHERE id = :id';
$list = 'SELECT id, name FROM items ORDER BY id';

compare('update', function () use ($pdo, $update, $item) {
    $statement = $pdo->prepare($update);
    $statement->bindValue(':id', $item->id, PDO::PARAM_INT);
    $statement->execute();
    return $statement->rowCount();
}, fn() => $db->execute($update, $item), 500);

compare('one', function () use ($pdo, $select, $item) {
    $statement = $pdo->prepare($select);
    $statement->bindValue(':id', $item->id, PDO::PARAM_INT);
    $statement->execute();
    $result = new Item(...$statement->fetch(PDO::FETCH_ASSOC));
    if ($statement->fetch(PDO::FETCH_ASSOC) !== false) {
        throw new RuntimeException('Unexpected second row.');
    }
    return $result;
}, fn() => $db->one($select, Item::class, $item), 500);

compare('all (50 rows)', function () use ($pdo, $list) {
    $statement = $pdo->prepare($list);
    $statement->execute();
    $items = [];
    while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
        $items[] = new Item(...$row);
    }
    return $items;
}, fn() => $db->all($list, Item::class), 200);
$pdo->rollBack();
