<?php
declare(strict_types=1);
// Journey 2: to_sql/from_sql + typed round-trip fidelity, edge values, custom SqlValue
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
function desc($v): string { return is_object($v) ? get_class($v) . '(' . var_export($v->value ?? null, true) . ')' : var_export($v, true); }

// --- helpers round-trip ---
check('to_sql string', from_sql(to_sql("foo bar")) === "foo bar");
check('to_sql float', from_sql(to_sql(1.0)) === 1.0);
check('to_sql int', from_sql(to_sql(1)) === 1);
check('to_sql null', from_sql(to_sql(null)) === null);
check('to_sql empty string', from_sql(to_sql("")) === "");
check('to_sql unicode', from_sql(to_sql("héllo→✓")) === "héllo→✓");
check('to_sql quotes', from_sql(to_sql("O'Reilly \"x\"")) === "O'Reilly \"x\"");
// direct construction
check('direct SqlString', (new TypeDb\SqlValue\SqlString("foo bar"))->value === "foo bar");
check('direct SqlFloat', (new TypeDb\SqlValue\SqlFloat(1.0))->value === 1.0);
check('direct SqlInteger', (new TypeDb\SqlValue\SqlInteger(1))->value === 1);
check('direct SqlNull no value prop', !property_exists(new TypeDb\SqlValue\SqlNull(), 'value'));

// to_sql with unsupported types (strict_types: bool/array/object)
foreach (['bool true' => true, 'bool false' => false] as $lbl => $bad) {
    try { $v = to_sql($bad); check("to_sql($lbl) throws TypeError", false, $v); }
    catch (TypeError $e) { check("to_sql($lbl) throws TypeError", true); }
    catch (Throwable $e) { check("to_sql($lbl) throws TypeError", false, get_class($e).': '.$e->getMessage()); }
}

// custom SqlValue: marker (no methods) must be rejected by from_sql/bind
class MarkerValue implements TypeDb\SqlValue\SqlValue {}
class FullCustom implements TypeDb\SqlValue\SqlValue {
    public function __construct(public readonly string $value) {}
    public function unwrap(): string { return $this->value; }
    public function toPdoParameter(): string { return $this->value; }
    public function pdoParameterType(): int { return PDO::PARAM_STR; }
}
try { from_sql(new MarkerValue()); check('from_sql(marker) throws InvalidArgumentException', false); }
catch (InvalidArgumentException $e) { check('from_sql(marker) throws InvalidArgumentException', true); }
catch (Throwable $e) { check('from_sql(marker) throws InvalidArgumentException', false, get_class($e)); }
check('from_sql(full custom) works', from_sql(new FullCustom("x")) === "x");

// --- DB round-trip: affinity-neutral vs typed columns ---
$c = new Connection(new PDO('sqlite::memory:'));
$c->quickQuery('create table neutral (a, b, c, d)'); // no column affinity
$c->quickQuery('create table typed (i integer, r real, t text)');
$vals = [
    ['int 0', to_sql(0)], ['int max', to_sql(PHP_INT_MAX)], ['int min', to_sql(PHP_INT_MIN)],
    ['float 0.1', to_sql(0.1)], ['float hi-prec', to_sql(1.2345678901234567)], ['float -2.5', to_sql(-2.5)],
    ['float 1e20', to_sql(1e20)], ['str num', to_sql("42")], ['str empty', to_sql("")], ['null', to_sql(null)],
];
foreach ($vals as [$lbl, $v]) {
    $r = $c->quickQuery('select ? as v, typeof(?) as stored', [$v, $v]);
    // note: two placeholders with same value - PDO binds both positions
    echo "  $lbl => ", desc($r[0]['v'] ?? null), " typeof=", ($r[0]['stored'] ?? null)->value ?? '?', "\n";
}
// specific assertions
$r = $c->quickQuery('select ? as v', [to_sql(PHP_INT_MAX)]);
check('PHP_INT_MAX round-trip int', ($r[0]['v']??null)->value === PHP_INT_MAX && $r[0]['v'] instanceof TypeDb\SqlValue\SqlInteger, $r);
$r = $c->quickQuery('select ? as v', [to_sql(1.2345678901234567)]);
check('hi-prec float bit-identical', ($r[0]['v']??null)->value === 1.2345678901234567, $r);
$r = $c->quickQuery('select ? as v', [to_sql("42")]);
check('string "42" stays SqlString', $r[0]['v'] instanceof TypeDb\SqlValue\SqlString && $r[0]['v']->value === "42", $r);
$r = $c->quickQuery('select ? as v', [to_sql(null)]);
check('null stays SqlNull', $r[0]['v'] instanceof TypeDb\SqlValue\SqlNull, $r);
// INF / -INF / NAN
$r = $c->quickQuery('select ? as v', [to_sql(INF)]);
check('INF round-trip SqlFloat INF', ($r[0]['v']??null) instanceof TypeDb\SqlValue\SqlFloat && $r[0]['v']->value === INF, $r);
$r = $c->quickQuery('select ? as v', [to_sql(-INF)]);
check('-INF round-trip', ($r[0]['v']??null)->value === -INF, $r);
try { $r = $c->quickQuery('select ? as v', [to_sql(NAN)]); check('NAN throws InvalidArgumentException', false, $r); }
catch (InvalidArgumentException $e) { check('NAN throws InvalidArgumentException', true, $e->getMessage()); }
catch (Throwable $e) { check('NAN throws InvalidArgumentException', false, get_class($e).': '.$e->getMessage()); }
// -0.0 : known SQLite storage constraint (#23 wontfix) - observe only, do not assert failure
$r = $c->quickQuery('select ? as v', [to_sql(-0.0)]);
$negZero = ($r[0]['v']??null); $isNeg = $negZero instanceof TypeDb\SqlValue\SqlFloat && fdiv(1.0, $negZero->value) === -INF;
echo ($isNeg ? "OBS" : "OBS"), " -0.0 readback sign preserved? ", $isNeg ? "yes" : "no (#23 known SQLite constraint)", " value=", var_export($negZero->value ?? null, true), "\n";
// blob bytes
$r = $c->quickQuery("select x'00ff10' as v");
echo "  blob x'00ff10' => ", desc($r[0]['v'] ?? null), "\n";
check('blob reads back as SqlString bytes', ($r[0]['v']??null) instanceof TypeDb\SqlValue\SqlString && ($r[0]['v']->value ?? null) === "\x00\xff\x10", $r);
// custom full SqlValue binds
$r = $c->quickQuery('select ? as v', [new FullCustom("custom-ok")]);
check('full custom SqlValue binds as string', ($r[0]['v']??null)->value === "custom-ok", $r);
// marker SqlValue in query must throw (not silently bind NULL per #7)
try { $r = $c->quickQuery('select ? as v', [new MarkerValue()]); check('marker in query throws InvalidArgumentException', false, $r); }
catch (InvalidArgumentException $e) { check('marker in query throws InvalidArgumentException', true); }
catch (Throwable $e) { check('marker in query throws InvalidArgumentException', false, get_class($e).': '.$e->getMessage()); }
// strtoupper of stored real via writer->reader in typed table
$c->quickQuery('insert into typed (i,r,t) values (?,?,?)', [to_sql(5), to_sql(0.1), to_sql("x")]);
$r = $c->quickQuery('select i,r,t from typed');
check('typed table readback', $r[0]['i']->value===5 && $r[0]['r']->value===0.1 && $r[0]['t']->value==="x", $r);
echo $fail === 0 ? "J2 ALL PASS\n" : "J2 FAILURES=$fail\n";
exit($fail === 0 ? 0 : 1);
