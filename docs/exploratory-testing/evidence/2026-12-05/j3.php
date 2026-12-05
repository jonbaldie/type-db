<?php
declare(strict_types=1);
// Journey 3: error/config recovery - errmodes, PDO attributes, placeholder misuse, literal/comment placeholders
require __DIR__ . '/../../../../vendor/autoload.php';
use TypeDb\Connection;
use function TypeDb\to_sql;

$fail = 0;
function check(string $label, bool $ok, mixed $detail = null): void {
    global $fail;
    echo ($ok ? "PASS" : "FAIL"), " $label";
    if (!$ok) { $fail++; echo " :: ", var_export($detail, true); }
    echo "\n";
}
function show(string $label, mixed $r): void { echo "  $label => ", json_encode(array_map(fn($row)=>array_map(fn($v)=>is_object($v)?get_class($v).'('.var_export($v->value??null,true).')':var_export($v,true), $row), (array)$r)), "\n"; }

// --- ERRMODE_SILENT: prepare failure (bad table) and execute failure (dup PK) ---
function silentConn(): Connection {
    $p = new PDO('sqlite::memory:'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT); return new Connection($p);
}
$c = silentConn();
try { $r = $c->quickQuery('select * from no_such_table'); check('SILENT bad table throws RuntimeException', false, $r); }
catch (RuntimeException $e) { check('SILENT bad table throws RuntimeException', true); echo "    msg: {$e->getMessage()}\n"; }
catch (Throwable $e) { check('SILENT bad table throws RuntimeException', false, get_class($e).': '.$e->getMessage()); }
$c->quickQuery('create table t (id integer primary key, v text)');
$c->quickQuery('insert into t values (?,?)', [to_sql(1), to_sql('a')]);
try { $c->quickQuery('insert into t values (?,?)', [to_sql(1), to_sql('dup')]); check('SILENT dup PK throws RuntimeException', false); }
catch (RuntimeException $e) { check('SILENT dup PK throws RuntimeException', true); echo "    msg: {$e->getMessage()}\n"; }
$r = $c->quickQuery('select count(*) as n from t'); check('SILENT dup PK leaves 1 row', $r[0]['n']->value===1, $r);
// EXCEPTION mode: same failures surface as PDOException (documented contract only for SILENT)
$p2 = new PDO('sqlite::memory:'); $p2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $c2 = new Connection($p2);
try { $c2->quickQuery('select * from no_such_table'); check('EXC bad table throws PDOException', false); }
catch (PDOException $e) { check('EXC bad table throws PDOException', true); }
catch (Throwable $e) { check('EXC bad table throws PDOException', false, get_class($e).': '.$e->getMessage()); }
$c2->quickQuery('create table t (id integer primary key)');
try { $c2->quickQuery('insert into t values (?)', [to_sql(1)]); $c2->quickQuery('insert into t values (?)', [to_sql(1)]); check('EXC dup PK throws PDOException', false); }
catch (PDOException $e) { check('EXC dup PK throws PDOException', true); }

// --- PDO attributes ---
// NULL_TO_STRING: null vs ''
$p3 = new PDO('sqlite::memory:'); $p3->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p3->setAttribute(PDO::ATTR_ORACLE_NULLS, PDO::NULL_TO_STRING); $c3 = new Connection($p3);
$r = $c3->quickQuery("select null as n, '' as e, 'x' as s");
check('NULL_TO_STRING null stays SqlNull', $r[0]['n'] instanceof TypeDb\SqlValue\SqlNull, $r);
check('NULL_TO_STRING empty string stays SqlString', $r[0]['e'] instanceof TypeDb\SqlValue\SqlString && $r[0]['e']->value==='', $r);
check('NULL_TO_STRING attr restored', $p3->getAttribute(PDO::ATTR_ORACLE_NULLS) === PDO::NULL_TO_STRING, $p3->getAttribute(PDO::ATTR_ORACLE_NULLS));
// STRINGIFY_FETCHES on SQLite
$p4 = new PDO('sqlite::memory:'); $p4->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p4->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true); $c4 = new Connection($p4);
$c4->quickQuery('create table s (i integer, r real, t text)');
$c4->quickQuery('insert into s values (?,?,?)', [to_sql(42), to_sql(1.5), to_sql('hi')]);
$r = $c4->quickQuery('select i, r, t from s'); show('STRINGIFY table cols', $r);
check('STRINGIFY table i is SqlInteger', ($r[0]['i']??null) instanceof TypeDb\SqlValue\SqlInteger && $r[0]['i']->value===42, $r);
check('STRINGIFY table r is SqlFloat', ($r[0]['r']??null) instanceof TypeDb\SqlValue\SqlFloat, $r);
$r = $c4->quickQuery('select 1 as i, 1.5 as r'); show('STRINGIFY expr cols', $r);
check('STRINGIFY expr 1 is SqlInteger', ($r[0]['i']??null) instanceof TypeDb\SqlValue\SqlInteger, $r);
check('STRINGIFY expr 1.5 is SqlFloat', ($r[0]['r']??null) instanceof TypeDb\SqlValue\SqlFloat, $r);
// ATTR_CASE upper: column names uppercased, float param restore
$p5 = new PDO('sqlite::memory:'); $p5->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p5->setAttribute(PDO::ATTR_CASE, PDO::CASE_UPPER); $c5 = new Connection($p5);
$r = $c5->quickQuery('select ? as v', [to_sql(2.5)]); show('CASE_UPPER float param', $r);
check('CASE_UPPER key is V upper (no leak)', array_key_exists('V', $r[0] ?? []), array_keys($r[0] ?? []));
check('CASE_UPPER float value', ($r[0]['V']??null) instanceof TypeDb\SqlValue\SqlFloat && $r[0]['V']->value===2.5, $r);

// --- placeholder misuse (documented InvalidArgumentException) ---
$cm = new Connection(new PDO('sqlite::memory:'));
$misuse = [
    'mixed keys' => ['select ? as v', [0=>to_sql(1), ':x'=>to_sql(2)]],
    'positional values + named ph' => ['select :x as v', [to_sql(1.5)]],
    'named values + positional ph' => ['select ? as v', [':x'=>to_sql(1.5)]],
    'named @-prefixed key' => ['select ? as v', ['@x'=>to_sql(1)]],
    'named $-prefixed key' => ['select ? as v', ['$x'=>to_sql(1)]],
];
foreach ($misuse as $lbl => [$sql, $vals]) {
    try { $r = $cm->quickQuery($sql, $vals); check("misuse $lbl throws InvalidArgumentException", false, $r); }
    catch (InvalidArgumentException $e) { check("misuse $lbl throws InvalidArgumentException", true); }
    catch (Throwable $e) { check("misuse $lbl throws InvalidArgumentException", false, get_class($e).': '.$e->getMessage()); }
}
// extra / missing values (under-binding #70 - observe)
try { $r = $cm->quickQuery('select ? as v', [to_sql(1), to_sql(2)]); echo "OBS extra values => ", json_encode($r), "\n"; } catch (Throwable $e) { echo "OBS extra values threw ", get_class($e), ": {$e->getMessage()}\n"; }
try { $r = $cm->quickQuery('select ? as v, ? as w', [to_sql(1)]); echo "OBS missing value => ", json_encode(array_map(fn($row)=>array_map(fn($v)=>$v->value??null,$row),$r)), "\n"; } catch (Throwable $e) { echo "OBS missing value threw ", get_class($e), ": {$e->getMessage()}\n"; }
try { $r = $cm->quickQuery('select :x as v', []); echo "OBS named no values => ", json_encode($r), "\n"; } catch (Throwable $e) { echo "OBS named no values threw ", get_class($e), ": {$e->getMessage()}\n"; }

// --- placeholders inside literals/comments must not consume/bind ---
$r = $cm->quickQuery("select '?' as q, ? as v", [to_sql(1.5)]);
check('? inside string literal ignored, float binds', ($r[0]['v']??null) instanceof TypeDb\SqlValue\SqlFloat && ($r[0]['q']??null)->value==='?', $r);
$r = $cm->quickQuery('select /* ? */ ? as v', [to_sql(1.5)]);
check('? inside block comment ignored', ($r[0]['v']??null) instanceof TypeDb\SqlValue\SqlFloat, $r);
$r = $cm->quickQuery("select 1 -- ?\n, ? as v", [to_sql(1.5)]);
check('? inside line comment (LF) ignored', ($r[0]['v']??null) instanceof TypeDb\SqlValue\SqlFloat, $r);
// CR-in-comment is #98 (open) - observe only to avoid duplicate filing
$r = $cm->quickQuery("select 1 -- ignored\r?\n, ? as v", [to_sql(1.5)]);
echo "OBS CR-comment (#98) => ", ($r[0]['v']??null) instanceof TypeDb\SqlValue\SqlString ? "SqlString (matches #98)" : "SqlFloat", "\n";
// repeated float placeholder / reused ?1
$r = $cm->quickQuery('select ?1 as a, ?1 as b', [to_sql(1.5)]);
check('reused ?1 float both SqlFloat', ($r[0]['a']??null) instanceof TypeDb\SqlValue\SqlFloat && ($r[0]['b']??null) instanceof TypeDb\SqlValue\SqlFloat, $r);
$r = $cm->quickQuery('select :x as a, :x as b', [':x'=>to_sql(1.5)]);
check('repeated :x float both SqlFloat', ($r[0]['a']??null) instanceof TypeDb\SqlValue\SqlFloat && ($r[0]['b']??null) instanceof TypeDb\SqlValue\SqlFloat, $r);
// multi-statement
try { $r = $cm->quickQuery('select 1 as a; select 2 as b'); echo "OBS multi-stmt => ", json_encode(array_map(fn($row)=>array_map(fn($v)=>$v->value??null,$row),$r)), "\n"; } catch (Throwable $e) { echo "OBS multi-stmt threw ", get_class($e), ": {$e->getMessage()}\n"; }
// empty / whitespace SQL
try { $r = $cm->quickQuery(''); echo "OBS empty SQL => ", json_encode($r), "\n"; } catch (Throwable $e) { echo "OBS empty SQL threw ", get_class($e), ": {$e->getMessage()}\n"; }
echo $fail === 0 ? "J3 ALL PASS\n" : "J3 FAILURES=$fail\n";
exit($fail === 0 ? 0 : 1);
