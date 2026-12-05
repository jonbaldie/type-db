<?php
declare(strict_types=1);
// Follow-up variations within J1-J3: CASE collisions, STRINGIFY declared types, precision ini, transactions, quoted placeholders
require __DIR__ . '/../../../../vendor/autoload.php';
use TypeDb\Connection;
use function TypeDb\to_sql;
$fail=0;
function check(string $label,bool $ok,mixed $d=null):void{global $fail;echo ($ok?"PASS":"FAIL")," $label";if(!$ok){$fail++;echo " :: ",var_export($d,true);}echo "\n";}
function desc($v):string{return is_object($v)?get_class($v).'('.var_export($v->value??null,true).')':var_export($v,true);}

// A. ATTR_CASE collision: select 1 as a, 2 as A under CASE_UPPER / CASE_LOWER
foreach ([PDO::CASE_UPPER=>'CASE_UPPER', PDO::CASE_LOWER=>'CASE_LOWER'] as $case=>$lbl) {
    $p=new PDO('sqlite::memory:'); $p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $p->setAttribute(PDO::ATTR_CASE,$case); $c=new Connection($p);
    try { $r=$c->quickQuery('select 1 as a, 2 as A'); echo "OBS $lbl a/A => ", json_encode(array_map(fn($row)=>array_map(fn($v)=>desc($v),$row),$r)), " keys=", json_encode(array_keys($r[0]??[])), "\n"; }
    catch(Throwable $e){ echo "OBS $lbl a/A threw ",get_class($e),": {$e->getMessage()}\n"; }
    // baseline without CASE: distinct keys a + A
    $c0=new Connection(new PDO('sqlite::memory:'));
    $r=$c0->quickQuery('select 1 as a, 2 as A'); echo "OBS no-CASE a/A => keys=", json_encode(array_keys($r[0]??[])), "\n";
}
// B. STRINGIFY with various declared types
$p=new PDO('sqlite::memory:'); $p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $p->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true); $c=new Connection($p);
$c->quickQuery('create table d (i integer, r real, n numeric(10,2), dec decimal(10,2), b boolean, dt datetime, bl blob)');
$c->quickQuery("insert into d values (42, 1.5, 42, 1.5, 1, '2024-01-02 03:04:05', x'00ff')");
$r=$c->quickQuery('select i, r, n, dec, b, dt, bl from d');
echo "OBS STRINGIFY declared => ", json_encode(array_map(fn($v)=>desc($v),$r[0]??[]), JSON_INVALID_UTF8_SUBSTITUTE), "\n";
// (column metadata for the same schema is printed below from a raw PDO handle)
// raw meta for comparison
$raw=new PDO('sqlite::memory:'); $raw->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);
$raw->exec('create table d (i integer, r real, n numeric(10,2), dec decimal(10,2), b boolean, dt datetime, bl blob)');
$raw->exec("insert into d values (42, 1.5, 42, 1.5, 1, '2024-01-02 03:04:05', x'00ff')");
$st=$raw->query('select i, r, n, dec, b, dt, bl from d');
for($i=0;$i<$st->columnCount();$i++){ $m=$st->getColumnMeta($i); echo "  meta {$m['name']}: native=",var_export($m['native_type']??null,true)," decl=",var_export($m['sqlite:decl_type']??null,true),"\n"; }
echo "  raw row: ", json_encode($st->fetch(PDO::FETCH_ASSOC), JSON_INVALID_UTF8_SUBSTITUTE), "\n";
// C. precision ini independence (README promise)
foreach ([['precision'=>2,'serialize_precision'=>2],['precision'=>17,'serialize_precision'=>17]] as $inis) {
    foreach($inis as $k=>$v) ini_set($k,(string)$v);
    $cc=new Connection(new PDO('sqlite::memory:'));
    $r=$cc->quickQuery('select ? as v',[to_sql(1.2345678901234567)]);
    $ok=($r[0]['v']??null)->value===1.2345678901234567;
    echo "OBS ini precision={$inis['precision']} hi-prec bit-identical? ",($ok?"yes":"NO")," got=",var_export($r[0]['v']->value??null,true),"\n";
}
ini_set('precision','14'); ini_set('serialize_precision','17');
// D. transactions: via PDO directly, and via quickQuery BEGIN/COMMIT/ROLLBACK
$pt=new PDO('sqlite::memory:'); $pt->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $ct=new Connection($pt);
$ct->quickQuery('create table tx (id integer primary key, v text)');
$pt->beginTransaction(); $ct->quickQuery('insert into tx values (?,?)',[to_sql(1),to_sql('a')]); $pt->rollBack();
$r=$ct->quickQuery('select count(*) as n from tx'); check('PDO tx rollBack discards quickQuery insert', $r[0]['n']->value===0,$r);
$pt->beginTransaction(); $ct->quickQuery('insert into tx values (?,?)',[to_sql(1),to_sql('a')]); $pt->commit();
$r=$ct->quickQuery('select count(*) as n from tx'); check('PDO tx commit keeps insert', $r[0]['n']->value===1,$r);
try { $r=$ct->quickQuery('BEGIN'); echo "OBS quickQuery BEGIN => ",json_encode($r)," inTx=",$pt->inTransaction()?"yes":"no","\n"; $ct->quickQuery('insert into tx values (?,?)',[to_sql(2),to_sql('b')]); $ct->quickQuery('ROLLBACK'); $r=$ct->quickQuery('select count(*) as n from tx'); echo "OBS after quickQuery BEGIN+insert+ROLLBACK count=",$r[0]['n']->value,"\n"; }
catch(Throwable $e){ echo "OBS quickQuery BEGIN threw ",get_class($e),": {$e->getMessage()}\n"; }
// E. quoted-identifier placeholders + escaped quotes + unterminated
$cm=new Connection(new PDO('sqlite::memory:'));
$r=$cm->quickQuery('select "?" as q, ? as v',[to_sql(1.5)]); check('? in double-quoted ident ignored', ($r[0]['v']??null) instanceof TypeDb\SqlValue\SqlFloat,$r);
try { $r=$cm->quickQuery("select 'it''s ?' as q, ? as v",[to_sql(1.5)]); check('escaped-quote literal ? ignored', ($r[0]['v']??null) instanceof TypeDb\SqlValue\SqlFloat,$r); } catch(Throwable $e){ check('escaped-quote literal ? ignored',false,get_class($e).': '.$e->getMessage()); }
try { $r=$cm->quickQuery("select 'unterminated ?, ? as v",[to_sql(1.5)]); echo "OBS unterminated string => ",json_encode($r),"\n"; } catch(Throwable $e){ echo "OBS unterminated string threw ",get_class($e),": {$e->getMessage()}\n"; }
try { $r=$cm->quickQuery('select /* unterminated ? as v',[to_sql(1.5)]); echo "OBS unterminated comment => ",json_encode($r),"\n"; } catch(Throwable $e){ echo "OBS unterminated comment threw ",get_class($e),": {$e->getMessage()}\n"; }
// F. named param case mismatch + unaliased duplicates + NUL string + function form + PRAGMA
try { $r=$cm->quickQuery('select :Amount as v',[':amount'=>to_sql(5)]); echo "OBS named case mismatch :Amount/:amount => ",json_encode(array_map(fn($row)=>array_map(fn($v)=>desc($v),$row),$r)),"\n"; } catch(Throwable $e){ echo "OBS named case mismatch threw ",get_class($e),": {$e->getMessage()}\n"; }
try { $r=$cm->quickQuery('select 1, 2'); echo "OBS select 1,2 unaliased => ",json_encode($r),"\n"; } catch(Throwable $e){ echo "OBS select 1,2 threw ",get_class($e),": {$e->getMessage()}\n"; }
$r=$cm->quickQuery('select ? as v',[to_sql("a\0b")]); echo "OBS NUL string => ",desc($r[0]['v']??null)," len=",strlen(($r[0]['v']??null)->value??''),"\n";
$r=TypeDb\quick_query($cm,'select ? as v',[to_sql(3)]); check('quick_query() function form works', ($r[0]['v']??null)->value===3,$r);
try { $r=$cm->quickQuery('PRAGMA user_version=5'); echo "OBS PRAGMA set => ",json_encode($r),"\n"; $r=$cm->quickQuery('PRAGMA user_version'); echo "OBS PRAGMA get => ",json_encode(array_map(fn($row)=>array_map(fn($v)=>desc($v),$row),$r)),"\n"; } catch(Throwable $e){ echo "OBS PRAGMA threw ",get_class($e),": {$e->getMessage()}\n"; }
echo $fail===0?"J4 ALL PASS\n":"J4 FAILURES=$fail\n";
exit($fail===0?0:1);
