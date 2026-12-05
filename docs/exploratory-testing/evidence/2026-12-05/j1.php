<?php
declare(strict_types=1);
// Journey 1: README consumer lifecycle on SQLite (file DB, reopen, DML, RETURNING)
require __DIR__ . '/../../../../vendor/autoload.php';
use TypeDb\Connection;
use function TypeDb\to_sql;
use function TypeDb\from_sql;

$fail = 0;
function check(string $label, bool $ok, mixed $detail = null): void {
    global $fail;
    echo ($ok ? "PASS" : "FAIL"), " $label";
    if (!$ok) { $fail++; echo " :: ", var_export($detail, true); }
    echo "\n";
}
function desc($v): string { return get_class($v) . '(' . var_export($v->value ?? null, true) . ')'; }

$dbFile = __DIR__ . '/j1.sqlite';
@unlink($dbFile);
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$c = new Connection($pdo);

// 1 README quick-start
$c->quickQuery('create table if not exists type_db_ft (id int not null, value varchar not null)');
$r = $c->quickQuery('insert into type_db_ft (id, value) values (?, ?), (?, ?)', [to_sql(1), to_sql('bar'), to_sql(2), to_sql('baz')]);
check('insert returns [] (DML no result cols)', $r === [], $r);
$res = $c->quickQuery('select id, value from type_db_ft where id = ? or value = ?', [to_sql(1), to_sql('baz')]);
check('README select 2 rows', count($res) === 2, $res);
check('README row0 id SqlInteger 1', ($res[0]['id'] ?? null) instanceof TypeDb\SqlValue\SqlInteger && $res[0]['id']->value === 1, $res[0] ?? null);
check('README row0 value SqlString bar', ($res[0]['value'] ?? null) instanceof TypeDb\SqlValue\SqlString && $res[0]['value']->value === 'bar', $res[0] ?? null);

// mixed types incl null/empty string/float in typed columns
$c->quickQuery('create table items (id integer primary key, name text, price real, note text)');
$c->quickQuery('insert into items (id,name,price,note) values (?,?,?,?),(?,?,?,?)', [to_sql(10), to_sql('widget'), to_sql(2.5), to_sql(null), to_sql(11), to_sql(''), to_sql(0.1), to_sql('hi')]);
$rows = $c->quickQuery('select id,name,price,note, typeof(id) as tid, typeof(name) as tname, typeof(price) as tprice, typeof(note) as tnote from items order by id');
foreach ($rows as $row) { echo "  row: ", json_encode(array_map(fn($v)=>desc($v), $row)), "\n"; }
check('price 2.5 SqlFloat', ($rows[0]['price'] ?? null) instanceof TypeDb\SqlValue\SqlFloat && abs($rows[0]['price']->value - 2.5) < 1e-12, $rows[0]['price'] ?? null);
check('price 0.1 SqlFloat', ($rows[1]['price'] ?? null) instanceof TypeDb\SqlValue\SqlFloat && $rows[1]['price']->value === 0.1, $rows[1]['price'] ?? null);
check('NULL note is SqlNull', ($rows[0]['note'] ?? null) instanceof TypeDb\SqlValue\SqlNull, $rows[0]['note'] ?? null);
check('empty string is SqlString "" not null', ($rows[1]['name'] ?? null) instanceof TypeDb\SqlValue\SqlString && $rows[1]['name']->value === '', $rows[1]['name'] ?? null);
check('typeof price real', ($rows[0]['tprice'] ?? null)->value === 'real', $rows[0]['tprice'] ?? null);

// named + numbered placeholders
$rn = $c->quickQuery('select :id as id, :val as v', [':id' => to_sql(7), ':val' => to_sql(1.5)]);
check('named float returns SqlFloat', ($rn[0]['v'] ?? null) instanceof TypeDb\SqlValue\SqlFloat, $rn);
$rn2 = $c->quickQuery('select :id as id', ['id' => to_sql(7)]); // without colon prefix
check('named without colon prefix binds', ($rn2[0]['id'] ?? null)->value === 7, $rn2);
$num = $c->quickQuery('select ?2 as b, ?1 as a', [to_sql(111), to_sql(222)]);
check('numbered ?2/?1 order', ($num[0]['a'] ?? null)->value === 111 && ($num[0]['b'] ?? null)->value === 222, $num);

// UPDATE / DELETE + RETURNING (SQLite)
// returning on table:
$upd2 = $c->quickQuery('update items set price=? where id=? returning id, price', [to_sql(3.5), to_sql(10)]);
check('UPDATE...RETURNING returns row with SqlFloat 3.5', count($upd2)===1 && ($upd2[0]['price']??null) instanceof TypeDb\SqlValue\SqlFloat && $upd2[0]['price']->value===3.5, $upd2);
$del = $c->quickQuery('delete from items where id=? returning id', [to_sql(11)]);
check('DELETE...RETURNING returns id 11', count($del)===1 && $del[0]['id']->value===11, $del);
$after = $c->quickQuery('select count(*) as n from items');
check('count after delete =1', $after[0]['n']->value === 1, $after);

// empty result + no-param select
$empty = $c->quickQuery('select id from items where id=?', [to_sql(999)]);
check('empty result = []', $empty === [], $empty);
$np = $c->quickQuery("select 1 as id, 'baz' as value");
check('no-param select types', ($np[0]['id']??null)->value===1 && ($np[0]['value']??null)->value==='baz', $np);

// duplicate column names rejected ?
try { $dup = $c->quickQuery('select 1 as a, 2 as a'); check('duplicate cols throws', false, $dup); }
catch (Throwable $e) { check('duplicate cols throws RuntimeException', $e instanceof RuntimeException, get_class($e).': '.$e->getMessage()); }

// reopen persistence
unset($c, $pdo);
$pdo2 = new PDO('sqlite:' . $dbFile);
$c2 = new Connection($pdo2);
$re = $c2->quickQuery('select id, price from items order by id');
check('reopen: 1 row price 3.5 persists', count($re)===1 && $re[0]['price']->value===3.5, $re);
$re2 = $c2->quickQuery('select id, value from type_db_ft order by id');
check('reopen: type_db_ft intact', count($re2)===2 && $re2[1]['value']->value==='baz', $re2);
unset($c2, $pdo2);
@unlink($dbFile);
echo $fail === 0 ? "J1 ALL PASS\n" : "J1 FAILURES=$fail\n";
exit($fail === 0 ? 0 : 1);
