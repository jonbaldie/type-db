<?php

declare(strict_types=1);

use TypeDb\RowHydrator;
use TypeDb\SqlValue\SqlFloat;
use TypeDb\SqlValue\SqlInteger;
use TypeDb\SqlValue\SqlNull;
use TypeDb\SqlValue\SqlString;
use TypeDb\SqlValue\SqlValue;

class RowHydratorTest extends \PHPUnit\Framework\TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        try {
            $this->pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }
    }

    private function execute(string $sql): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $this->assertInstanceOf(\PDOStatement::class, $statement);
        $this->assertTrue($statement->execute());

        return $statement;
    }

    private static function identity(): \Closure
    {
        return static fn (string $name): string => $name;
    }

    /**
     * @test
     */
    public function it_hydrates_every_row_into_sql_values()
    {
        $statement = $this->execute(
            "select 1 as i, 2.5 as f, 'x' as s, null as n union all select 2, 3.5, 'y', null"
        );

        $this->assertEquals(
            [
                ['i' => new SqlInteger(1), 'f' => new SqlFloat(2.5), 's' => new SqlString('x'), 'n' => new SqlNull()],
                ['i' => new SqlInteger(2), 'f' => new SqlFloat(3.5), 's' => new SqlString('y'), 'n' => new SqlNull()],
            ],
            (new RowHydrator($statement, self::identity()))->fetchAll()
        );
    }

    /**
     * @test
     */
    public function it_hydrates_native_booleans_as_integers_without_losing_null()
    {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('columnCount')->willReturn(1);
        $statement->method('getColumnMeta')->willReturn(['name' => 'v', 'native_type' => 'bool']);
        $statement->method('fetch')->willReturnOnConsecutiveCalls(['v' => true], ['v' => false], ['v' => null], false);

        $this->assertEquals(
            [['v' => new SqlInteger(1)], ['v' => new SqlInteger(0)], ['v' => new SqlNull()]],
            (new RowHydrator($statement, self::identity()))->fetchAll()
        );
    }

    /**
     * @test
     * @dataProvider unsupported_payloads
     */
    public function it_rejects_unsupported_payloads_instead_of_returning_null(mixed $value, string $type)
    {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('columnCount')->willReturn(1);
        $statement->method('getColumnMeta')->willReturn(['name' => 'v']);
        $statement->method('fetch')->willReturnOnConsecutiveCalls(['v' => $value], false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unsupported PDO result type: ' . $type);

        (new RowHydrator($statement, self::identity()))->fetchAll();
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function unsupported_payloads(): array
    {
        return [
            'array' => [[], 'array'],
            'object' => [new \stdClass(), 'stdClass'],
        ];
    }

    /**
     * @test
     */
    public function it_throws_when_fetch_fails_in_silent_mode()
    {
        // Mocked so the failure deterministically happens while fetching, on
        // every SQLite version: some versions surface this overflow at
        // execute() instead (already covered by the quick-query test).
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('columnCount')->willReturn(1);
        $statement->method('getColumnMeta')->willReturn(['name' => 'v']);
        $statement->method('fetch')->willReturnOnConsecutiveCalls(['v' => 1], false);
        $statement->method('errorInfo')->willReturn(['HY000', 1, 'integer overflow']);

        try {
            (new RowHydrator($statement, self::identity(), 'select 1 as v union all select abs(-9223372036854775808)'))->fetchAll();

            $this->fail('Expected RowHydrator to throw when fetching fails in silent mode.');
        } catch (\RuntimeException $error) {
            $message = $error->getMessage();

            $this->assertStringContainsString('Failed to fetch query [HY000/1]: ', $message);
            $this->assertStringContainsString('integer overflow', $message);
            $this->assertStringContainsString('. SQL: select 1 as v union all select abs(-9223372036854775808)', $message);
        }
    }

    /**
     * @test
     */
    public function it_returns_the_full_result_for_a_normal_query_in_silent_mode()
    {
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);
        $statement = $this->execute('select 1 as v union all select 2');

        $this->assertEquals(
            [['v' => new SqlInteger(1)], ['v' => new SqlInteger(2)]],
            (new RowHydrator($statement, self::identity()))->fetchAll()
        );
    }

    /**
     * @test
     */
    public function it_returns_no_rows_for_an_empty_result_set()
    {
        $statement = $this->execute('select 1 as id where 0');

        $this->assertSame([], (new RowHydrator($statement, self::identity()))->fetchAll());
    }

    /**
     * @test
     */
    public function it_applies_the_column_name_normalizer_to_result_keys()
    {
        $statement = $this->execute('select 1 as raw_a, 2 as raw_b');

        $rows = (new RowHydrator(
            $statement,
            static fn (string $name): string => str_replace('raw_', '', $name),
        ))->fetchAll();

        $this->assertEquals([['a' => new SqlInteger(1), 'b' => new SqlInteger(2)]], $rows);
    }

    /**
     * @test
     */
    public function it_rejects_column_names_that_collide_after_normalization()
    {
        $statement = $this->execute('select 1 as x_a, 2 as y_a, 3 as b, 4 as b');

        try {
            new RowHydrator(
                $statement,
                static fn (string $name): string => preg_replace('/^[xy]_/', '', $name) ?? $name,
                'select original',
            );

            $this->fail('Expected RowHydrator to reject duplicate column names.');
        } catch (\RuntimeException $error) {
            $this->assertSame(
                'Failed to interpret query [HY000/unknown]: Duplicate column names in result set: a, b. SQL: select original',
                $error->getMessage()
            );
        }
    }

    /**
     * @test
     */
    public function it_reports_the_statement_sql_when_no_sql_is_given()
    {
        $statement = $this->execute('select 1 as id, 2 as id');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Duplicate column names in result set: id. SQL: select 1 as id, 2 as id');

        new RowHydrator($statement, self::identity());
    }

    /**
     * @test
     */
    public function it_normalizes_column_names_under_pdo_attr_case()
    {
        $this->pdo->setAttribute(\PDO::ATTR_CASE, \PDO::CASE_UPPER);
        $statement = $this->execute('select 1 as raw_id');

        $rows = (new RowHydrator(
            $statement,
            static fn (string $name): string => str_replace('RAW_', '', $name),
        ))->fetchAll();

        $this->assertEquals([['ID' => new SqlInteger(1)]], $rows);
    }

    /**
     * @test
     */
    public function it_rejects_column_names_that_collide_under_pdo_attr_case()
    {
        $this->pdo->setAttribute(\PDO::ATTR_CASE, \PDO::CASE_LOWER);
        $statement = $this->execute("select 1 as A, 'x' as a");

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Duplicate column names in result set: a.');

        new RowHydrator($statement, self::identity());
    }

    /**
     * @test
     */
    public function it_reads_each_rows_own_sqlite_storage_class()
    {
        $this->pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
        $statement = $this->execute("select 7 as v union all select 'abc' union all select 1.5");

        $this->assertEquals(
            [
                ['v' => new SqlInteger(7)],
                ['v' => new SqlString('abc')],
                ['v' => new SqlFloat(1.5)],
            ],
            (new RowHydrator($statement, self::identity()))->fetchAll()
        );
    }

    /**
     * @test
     */
    public function it_resolves_stringified_infinities()
    {
        $this->pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
        $statement = $this->execute('select 9e999 as p, -9e999 as n, 1.5 as f');

        $row = (new RowHydrator($statement, self::identity()))->fetchAll()[0];

        $this->assertSame(INF, $row['p']->value);
        $this->assertSame(-INF, $row['n']->value);
        $this->assertSame(1.5, $row['f']->value);
    }

    /**
     * @test
     */
    public function it_types_stringified_table_columns()
    {
        $this->pdo->exec('create table type_db_rh_decl (i bigint, f double precision, t varchar(10))');
        $this->pdo->exec("insert into type_db_rh_decl values (5, 2.5, 'x')");
        $this->pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
        $statement = $this->execute('select i, f, t from type_db_rh_decl');

        $this->assertEquals(
            [['i' => new SqlInteger(5), 'f' => new SqlFloat(2.5), 't' => new SqlString('x')]],
            (new RowHydrator($statement, self::identity()))->fetchAll()
        );
    }

    /**
     * @test
     */
    public function it_reads_column_metadata_only_for_cells_that_need_a_kind()
    {
        $this->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [MetaCountingStatement::class, []]);
        $statement = $this->execute(
            'select 1 as a, 2.5 as b, null as c union all select 2, 3.5, null union all select 3, 4.5, null'
        );
        $this->assertInstanceOf(MetaCountingStatement::class, $statement);

        (new RowHydrator($statement, self::identity()))->fetchAll();

        $this->assertSame(3, $statement->metaCalls);
    }

    /**
     * @test
     */
    public function it_returns_no_rows_for_a_statement_without_result_columns()
    {
        $this->execute('create table r (x integer)');
        $this->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [EmptyRowPerAffectedRowStatement::class, []]);
        $statement = $this->execute('insert into r values (1), (2)');
        $this->assertSame([], $statement->fetch(\PDO::FETCH_ASSOC));

        $statement = $this->execute('update r set x = x + 1');

        $this->assertSame([], (new RowHydrator($statement, self::identity()))->fetchAll());
    }

    /**
     * @test
     * @dataProvider stringified_driver_numbers
     */
    public function it_types_stringified_numbers_by_driver_native_type(string $nativeType, string $value, SqlValue $expected)
    {
        $this->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [NativeTypeStatement::class, [$nativeType]]);
        $statement = $this->execute('select ? as v');
        $this->assertTrue($statement->execute([$value]));

        $this->assertEquals([['v' => $expected]], (new RowHydrator($statement, self::identity()))->fetchAll());
    }

    /**
     * @test
     */
    public function it_resolves_stringified_postgresql_nan()
    {
        $this->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [NativeTypeStatement::class, ['float8']]);
        $statement = $this->execute("select 'NaN' as v");

        $value = (new RowHydrator($statement, self::identity()))->fetchAll()[0]['v'];

        $this->assertInstanceOf(SqlFloat::class, $value);
        $this->assertNan($value->value);
    }

    /**
     * Native type names reported by pdo_pgsql and pdo_mysql's getColumnMeta().
     *
     * @return array<string, array{string, string, SqlValue}>
     */
    public static function stringified_driver_numbers(): array
    {
        return [
            'pgsql bool true' => ['bool', '1', new SqlInteger(1)],
            'pgsql bool false' => ['bool', '0', new SqlInteger(0)],
            'pgsql bool false empty' => ['bool', '', new SqlInteger(0)],
            'pgsql int2' => ['int2', '1', new SqlInteger(1)],
            'pgsql int4' => ['int4', '-2', new SqlInteger(-2)],
            'pgsql int8' => ['int8', '9223372036854775807', new SqlInteger(PHP_INT_MAX)],
            'pgsql oid' => ['oid', '2024', new SqlInteger(2024)],
            'pgsql float4' => ['float4', '1.5', new SqlFloat(1.5)],
            'pgsql float8' => ['float8', '0.1', new SqlFloat(0.1)],
            'pgsql float8 infinity' => ['float8', 'Infinity', new SqlFloat(INF)],
            'pgsql float8 negative infinity' => ['float8', '-Infinity', new SqlFloat(-INF)],
            'pgsql numeric' => ['numeric', '1.50', new SqlString('1.50')],
            'mysql TINY' => ['TINY', '1', new SqlInteger(1)],
            'mysql SHORT' => ['SHORT', '2', new SqlInteger(2)],
            'mysql INT24' => ['INT24', '3', new SqlInteger(3)],
            'mysql NEWDECIMAL' => ['NEWDECIMAL', '3.25', new SqlString('3.25')],
        ];
    }
}

class MetaCountingStatement extends \PDOStatement
{
    public int $metaCalls = 0;

    protected function __construct()
    {
    }

    public function getColumnMeta(int $column): array|false
    {
        $this->metaCalls++;

        return parent::getColumnMeta($column);
    }
}

/**
 * Mimics pdo_pgsql, which yields an empty array per affected row when a
 * statement has no result columns.
 */
class EmptyRowPerAffectedRowStatement extends \PDOStatement
{
    private int $emptyRows = 0;

    protected function __construct()
    {
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0,
    ): mixed {
        if ($this->columnCount() === 0 && $this->emptyRows < $this->rowCount()) {
            $this->emptyRows++;

            return [];
        }

        return parent::fetch($mode, $cursorOrientation, $cursorOffset);
    }
}

/**
 * Reports a fixed driver native type for every column, as pdo_pgsql and
 * pdo_mysql do, in place of SQLite's per-row storage class.
 */
class NativeTypeStatement extends \PDOStatement
{
    protected function __construct(private readonly string $nativeType)
    {
    }

    public function getColumnMeta(int $column): array|false
    {
        $meta = parent::getColumnMeta($column);
        if ($meta === false) {
            return false;
        }

        unset($meta['sqlite:decl_type']);
        $meta['native_type'] = $this->nativeType;

        return $meta;
    }
}
