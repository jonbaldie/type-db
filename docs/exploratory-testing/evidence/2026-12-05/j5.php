<?php
declare(strict_types=1);
require __DIR__ . '/../../../../vendor/autoload.php';
use TypeDb\Connection;
use function TypeDb\to_sql;
$p=new PDO('sqlite::memory:'); $p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $p->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true); $c=new Connection($p);
$c->quickQuery('create table d (i integer, r real, n numeric(10,2), dec decimal(10,2), b boolean, dt datetime, bl blob)');
$c->quickQuery("insert into d values (42, 1.5, 42, 1.5, 1, '2024-01-02 03:04:05', x'00ff')");
$r=$c->quickQuery('select i, r, n, dec, b, dt, bl from d');
foreach (($r[0]??[]) as $k=>$v) { echo "$k => ", get_class($v), " ", var_export($v->value??null,true), "\n"; }
// raw stringify row for ground truth
$st=$p->query('select i, r, n, dec, b, dt, bl from d'); $raw=$st->fetch(PDO::FETCH_ASSOC);
foreach ($raw as $k=>$v) echo "raw $k => ", var_export($v,true), "\n";
// without stringify for comparison
$p2=new PDO('sqlite::memory:'); $p2->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $c2=new Connection($p2);
$c2->quickQuery('create table d (i integer, r real, n numeric(10,2), dec decimal(10,2), b boolean, dt datetime, bl blob)');
$c2->quickQuery("insert into d values (42, 1.5, 42, 1.5, 1, '2024-01-02 03:04:05', x'00ff')");
$r2=$c2->quickQuery('select i, r, n, dec, b, dt, bl from d');
foreach (($r2[0]??[]) as $k=>$v) { echo "nostr $k => ", get_class($v), " ", var_export($v->value??null,true), "\n"; }
