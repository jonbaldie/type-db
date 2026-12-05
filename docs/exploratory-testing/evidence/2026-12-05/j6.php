<?php
declare(strict_types=1);
require __DIR__ . '/../../../../vendor/autoload.php';
use TypeDb\Connection;
use function TypeDb\to_sql;
$c=new Connection(new PDO('sqlite::memory:'));
function show(string $l, mixed $r): void { echo "$l keys=", json_encode(array_keys($r[0]??[])), " vals=", json_encode(array_map(fn($v)=>get_class($v).'('.var_export($v->value??null,true).')', $r[0]??[])), "\n"; }
show('unaliased ? float', $c->quickQuery('select ?', [to_sql(1.5)]));
show('unaliased ? int', $c->quickQuery('select ?', [to_sql(1)]));
show('unaliased :x float', $c->quickQuery('select :x', [':x'=>to_sql(1.5)]));
show('expr ?*2 float', $c->quickQuery('select ? * 2', [to_sql(1.5)]));
show('expr -? float', $c->quickQuery('select -?', [to_sql(1.5)]));
show('expr coalesce float', $c->quickQuery('select coalesce(?, 0.0)', [to_sql(1.5)]));
show('IN list floats', $c->quickQuery('select count(*) as n from (select 1 as x union select 2) where x in (?, ?, ?)', [to_sql(1.5), to_sql(2.0), to_sql(3.5)]));
show('unicode alias', $c->quickQuery("select 1 as \"café col\""));
show('true literal', $c->quickQuery('select true as v'));
show('false literal', $c->quickQuery('select false as v'));
show('json extract', $c->quickQuery("select json_extract('{\"a\": 42}', '$.a') as v"));
show('date fn', $c->quickQuery("select date('2024-01-02') as v"));
// CASE_UPPER unaliased float
$p=new PDO('sqlite::memory:'); $p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $p->setAttribute(PDO::ATTR_CASE,PDO::CASE_UPPER); $cu=new Connection($p);
show('CASE_UPPER unaliased ? float', $cu->quickQuery('select ?', [to_sql(1.5)]));
show('CASE_UPPER unaliased :x float', $cu->quickQuery('select :x', [':x'=>to_sql(1.5)]));
// join duplicate id cols (no aliases)
$c->quickQuery('create table a (id integer primary key, v text)'); $c->quickQuery('create table b (id integer primary key, w text)');
try { $r=$c->quickQuery('select a.id, b.id from a join b on a.id=b.id'); echo "OBS join dup id => ", json_encode($r), "\n"; } catch(Throwable $e){ echo "OBS join dup id threw ",get_class($e),": {$e->getMessage()}\n"; }
// #99 replay x3 (known open - observe only)
for ($i=1;$i<=3;$i++) {
  $p9=new PDO('sqlite::memory:'); $p9->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_SILENT); $c9=new Connection($p9);
  $sql='WITH t(x) AS (VALUES(1),(2)) SELECT CASE WHEN x=2 THEN abs(-9223372036854775808) ELSE x END AS v FROM t';
  try { $rows=$c9->quickQuery($sql); echo "OBS #99 run$i returned ",count($rows)," row(s)\n"; } catch(Throwable $e){ echo "OBS #99 run$i threw ",get_class($e),"\n"; }
}
// #98 replay x3 (known open - observe only)
for ($i=1;$i<=3;$i++) {
  $c8=new Connection(new PDO('sqlite::memory:'));
  $r=$c8->quickQuery("select 1 -- ignored\r?\n, ? as v", [to_sql(1.5)]);
  echo "OBS #98 run$i v=", get_class($r[0]['v']??new stdClass()), " ", var_export(($r[0]['v']??null)->value??null,true), "\n";
}
// many params
$vals=[]; for($i=0;$i<50;$i++) $vals[]=to_sql((float)$i+0.5);
$sql='select '.implode(', ', array_map(fn($i)=>"? as v$i", range(0,49)));
$r=$c->quickQuery($sql,$vals); echo "OBS 50 float params first=",var_export($r[0]['v0']->value??null,true)," last=",var_export($r[0]['v49']->value??null,true)," allFloat=", (array_reduce($r[0], fn($carry,$v)=>$carry && $v instanceof TypeDb\SqlValue\SqlFloat, true)?"yes":"NO"), "\n";
