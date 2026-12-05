<?php

declare(strict_types=1);

class QuickQueryTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @test
     */
    public function the_connection_method_defaults_sql_values()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['id' => new \TypeDb\SqlValue\SqlInteger(1)]],
            $connection->quickQuery('select 1 as id')
        );
    }

    /**
     * @test
     */
    public function the_connection_method_accepts_explicit_sql_values()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['id' => new \TypeDb\SqlValue\SqlString('bar')]],
            $connection->quickQuery('select ? as id', [\TypeDb\to_sql('bar')])
        );
    }

    /**
     * @test
     */
    public function it_writes_and_fetches_data()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table if not exists type_db_ft ( id int not null, value varchar not null )',
            []
        );

        \TypeDb\quick_query(
            $connection,
            'insert into type_db_ft (id, value) values (?, ?), (?, ?)',
            [\TypeDb\to_sql(1), \TypeDb\to_sql('bar'), \TypeDb\to_sql(2), \TypeDb\to_sql('baz')]
        );

        \TypeDb\quick_query(
            $connection,
            'insert into type_db_ft (id, value) values (?, ?), (?, ?)',
            [\TypeDb\to_sql(3), \TypeDb\to_sql('jar'), \TypeDb\to_sql(4), \TypeDb\to_sql('jaz')]
        );

        \TypeDb\quick_query(
            $connection,
            'delete from type_db_ft where id in (?, ?)',
            [\TypeDb\to_sql(3), \TypeDb\to_sql(4)]
        );

        $result = \TypeDb\quick_query(
            $connection,
            "select id, value from type_db_ft where id = ? or value = ?",
            [\TypeDb\to_sql(1), \TypeDb\to_sql('baz')]
        );

        $expected = [
            [
                'id' => new \TypeDb\SqlValue\SqlInteger(1),
                'value' => new \TypeDb\SqlValue\SqlString('bar'),
            ],
            [
                'id' => new \TypeDb\SqlValue\SqlInteger(2),
                'value' => new \TypeDb\SqlValue\SqlString('baz'),
            ],
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_handles_nulls_from_sql()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table if not exists type_db_null ( id int not null, value varchar null )',
            []
        );

        \TypeDb\quick_query(
            $connection,
            'insert into type_db_null (id, value) values (?, ?), (?, ?)',
            [\TypeDb\to_sql(1), \TypeDb\to_sql('bar'), \TypeDb\to_sql(2), \TypeDb\to_sql(null)]
        );

        $result = \TypeDb\quick_query(
            $connection,
            "select id, value from type_db_null where id = ? or value is null",
            [\TypeDb\to_sql(1)]
        );

        $expected = [
            [
                'id' => new \TypeDb\SqlValue\SqlInteger(1),
                'value' => new \TypeDb\SqlValue\SqlString('bar'),
            ],
            [
                'id' => new \TypeDb\SqlValue\SqlInteger(2),
                'value' => new \TypeDb\SqlValue\SqlNull(),
            ],
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_preserves_sql_nulls_when_pdo_converts_them_to_strings()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->exec('create table type_db_null_to_string (i integer, f real, label text)');
        $pdo->exec("insert into type_db_null_to_string values (null, null, ''), (7, 1.5, '')");
        $pdo->setAttribute(\PDO::ATTR_ORACLE_NULLS, \PDO::NULL_TO_STRING);
        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'i' => new \TypeDb\SqlValue\SqlNull(),
                    'f' => new \TypeDb\SqlValue\SqlNull(),
                    'label' => new \TypeDb\SqlValue\SqlString(''),
                ],
                [
                    'i' => new \TypeDb\SqlValue\SqlInteger(7),
                    'f' => new \TypeDb\SqlValue\SqlFloat(1.5),
                    'label' => new \TypeDb\SqlValue\SqlString(''),
                ],
            ],
            $connection->quickQuery('select i, f, label from type_db_null_to_string')
        );

        $this->assertSame(\PDO::NULL_TO_STRING, $pdo->getAttribute(\PDO::ATTR_ORACLE_NULLS));
    }

    /**
     * @test
     */
    public function it_returns_non_associative_data()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $result = \TypeDb\quick_query(
            $connection,
            "select 1 as `0`, 'baz' as `1`",
        );

        $expected = [
            [
                0 => new \TypeDb\SqlValue\SqlInteger(1),
                1 => new \TypeDb\SqlValue\SqlString('baz'),
            ]
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_returns_associative_data()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $result = \TypeDb\quick_query(
            $connection,
            "select 1 as id, 'baz' as value",
        );

        $expected = [
            [
                'id' => new \TypeDb\SqlValue\SqlInteger(1),
                'value' => new \TypeDb\SqlValue\SqlString('baz'),
            ]
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_preserves_sqlite_column_names_for_unaliased_selects()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $result = \TypeDb\quick_query(
            $connection,
            'select 1'
        );

        $expected = [
            [
                1 => new \TypeDb\SqlValue\SqlInteger(1),
            ],
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_preserves_unaliased_column_names_for_sqlite_float_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $namedResult = \TypeDb\quick_query(
            $connection,
            'select :v',
            [':v' => \TypeDb\to_sql(1.5)]
        );

        $positionalResult = \TypeDb\quick_query(
            $connection,
            'select ?',
            [\TypeDb\to_sql(1.5)]
        );

        $multipleResult = \TypeDb\quick_query(
            $connection,
            'select :v, :w',
            [':v' => \TypeDb\to_sql(1.5), ':w' => \TypeDb\to_sql(2.5)]
        );

        $aliasedResult = \TypeDb\quick_query(
            $connection,
            'select :v as v',
            [':v' => \TypeDb\to_sql(1.5)]
        );

        $storageClassResult = \TypeDb\quick_query(
            $connection,
            'select typeof(?) as storage_class',
            [\TypeDb\to_sql(1.5)]
        );

        $this->assertEquals(
            [[':v' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            $namedResult
        );

        $this->assertEquals(
            [['?' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            $positionalResult
        );

        $this->assertEquals(
            [[
                ':v' => new \TypeDb\SqlValue\SqlFloat(1.5),
                ':w' => new \TypeDb\SqlValue\SqlFloat(2.5),
            ]],
            $multipleResult
        );

        $this->assertEquals(
            [['v' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            $aliasedResult
        );

        $this->assertEquals(
            [['storage_class' => new \TypeDb\SqlValue\SqlString('real')]],
            $storageClassResult
        );
    }

    /**
     * @test
     */
    public function it_maps_stringified_numeric_columns_from_sql_types()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table if not exists type_db_stringify ( id integer not null, amount real not null, label varchar not null )',
            []
        );

        \TypeDb\quick_query(
            $connection,
            'insert into type_db_stringify (id, amount, label) values (?, ?, ?)',
            [\TypeDb\to_sql(1), \TypeDb\to_sql(1.5), \TypeDb\to_sql('1')]
        );

        $result = \TypeDb\quick_query(
            $connection,
            'select id, amount, label from type_db_stringify',
            []
        );

        $expected = [
            [
                'id' => new \TypeDb\SqlValue\SqlInteger(1),
                'amount' => new \TypeDb\SqlValue\SqlFloat(1.5),
                'label' => new \TypeDb\SqlValue\SqlString('1'),
            ],
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_maps_numeric_columns_from_sql_types_without_stringify()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table if not exists type_db_types ( id integer not null, amount real not null, label varchar not null )',
            []
        );

        \TypeDb\quick_query(
            $connection,
            'insert into type_db_types (id, amount, label) values (?, ?, ?)',
            [\TypeDb\to_sql(1), \TypeDb\to_sql(1.5), \TypeDb\to_sql('1')]
        );

        $result = \TypeDb\quick_query(
            $connection,
            'select id, amount, label from type_db_types',
            []
        );

        $expected = [
            [
                'id' => new \TypeDb\SqlValue\SqlInteger(1),
                'amount' => new \TypeDb\SqlValue\SqlFloat(1.5),
                'label' => new \TypeDb\SqlValue\SqlString('1'),
            ],
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_preserves_runtime_sqlite_value_kinds_per_cell()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table type_db_runtime_kinds ( integer_value integer, real_value real )'
        );

        $pdo->exec("insert into type_db_runtime_kinds (integer_value, real_value) values (1.5, 'abc')");

        $this->assertEquals(
            [
                [
                    'integer_value' => new \TypeDb\SqlValue\SqlFloat(1.5),
                    'real_value' => new \TypeDb\SqlValue\SqlString('abc'),
                ],
            ],
            \TypeDb\quick_query($connection, 'select integer_value, real_value from type_db_runtime_kinds')
        );

        $this->assertEquals(
            [
                ['value' => new \TypeDb\SqlValue\SqlInteger(1)],
                ['value' => new \TypeDb\SqlValue\SqlFloat(1.5)],
            ],
            \TypeDb\quick_query($connection, 'select 1 as value union all select 1.5')
        );
    }

    /**
     * @test
     */
    public function it_preserves_numeric_parameter_storage_classes_without_column_affinity()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table type_db_numeric_parameters (integer_value, real_value blob)'
        );

        \TypeDb\quick_query(
            $connection,
            'insert into type_db_numeric_parameters (integer_value, real_value) values (?, ?)',
            [
                new \TypeDb\SqlValue\SqlInteger(7),
                new \TypeDb\SqlValue\SqlFloat(1.5),
            ]
        );

        $this->assertSame(
            ['integer', 'real'],
            $pdo
                ->query('select typeof(integer_value), typeof(real_value) from type_db_numeric_parameters')
                ->fetch(\PDO::FETCH_NUM)
        );

        $this->assertEquals(
            [
                [
                    'integer_value' => new \TypeDb\SqlValue\SqlInteger(7),
                    'real_value' => new \TypeDb\SqlValue\SqlFloat(1.5),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select integer_value, real_value from type_db_numeric_parameters'
            )
        );
    }

    /**
     * @test
     */
    public function it_rejects_named_values_mixed_with_positional_values()
    {
        $connection = new \TypeDb\Connection(new \PDO('sqlite::memory:'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('binding');
        \TypeDb\quick_query($connection, 'select ? as pos, :name as named', [
            'name' => \TypeDb\to_sql(1.5),
            0 => \TypeDb\to_sql('test'),
        ]);
    }

    /**
     * @test
     */
    public function it_casts_float_values_bound_to_digit_prefixed_named_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['res' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :1a as res',
                [':1a' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [['res' => new \TypeDb\SqlValue\SqlFloat(2.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :1 as res',
                [':1' => \TypeDb\to_sql(2.5)]
            )
        );

        $this->assertEquals(
            [['res' => new \TypeDb\SqlValue\SqlString('test')]],
            \TypeDb\quick_query(
                $connection,
                'select :1s as res',
                [':1s' => \TypeDb\to_sql('test')]
            )
        );
    }

    /**
     * @test
     */
    public function it_maps_nulls_when_fetches_are_stringified()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table if not exists type_db_stringify_null ( id integer not null, amount real null, label varchar null )',
            []
        );

        \TypeDb\quick_query(
            $connection,
            'insert into type_db_stringify_null (id, amount, label) values (?, ?, ?)',
            [\TypeDb\to_sql(1), \TypeDb\to_sql(null), \TypeDb\to_sql(null)]
        );

        $result = \TypeDb\quick_query(
            $connection,
            'select id, amount, label from type_db_stringify_null',
            []
        );

        $expected = [
            [
                'id' => new \TypeDb\SqlValue\SqlInteger(1),
                'amount' => new \TypeDb\SqlValue\SqlNull(),
                'label' => new \TypeDb\SqlValue\SqlNull(),
            ],
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_maps_stringified_integer_after_a_null_row()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table if not exists type_db_stringify_null_first ( id integer )',
            []
        );

        \TypeDb\quick_query(
            $connection,
            'insert into type_db_stringify_null_first (id) values (?), (?)',
            [\TypeDb\to_sql(null), \TypeDb\to_sql(1)]
        );

        $result = \TypeDb\quick_query(
            $connection,
            'select id from type_db_stringify_null_first order by id is not null',
            []
        );

        $expected = [
            ['id' => new \TypeDb\SqlValue\SqlNull()],
            ['id' => new \TypeDb\SqlValue\SqlInteger(1)],
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     */
    public function it_throws_when_prepare_returns_false_in_silent_mode()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select * from'
            );

            $this->fail('Expected quick_query() to throw when prepare() returns false.');
        } catch (\RuntimeException $error) {
            $message = $error->getMessage();

            $this->assertStringContainsString('Failed to prepare query [', $message);
            $this->assertStringContainsString(']: ', $message);
            $this->assertStringContainsString('. SQL: select * from', $message);
        }
    }

    /**
     * @test
     */
    public function it_throws_when_execute_returns_false_in_silent_mode()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query(
            $connection,
            'create table if not exists type_db_exec_fail ( id int not null, value varchar not null )',
            []
        );

        try {
            \TypeDb\quick_query(
                $connection,
                'insert into type_db_exec_fail (id, value) values (?, ?)',
                [\TypeDb\to_sql(1), \TypeDb\to_sql(null)]
            );

            $this->fail('Expected quick_query() to throw when execute() returns false.');
        } catch (\RuntimeException $error) {
            $message = $error->getMessage();

            $this->assertStringContainsString('Failed to execute query [23000/19]: ', $message);
            $this->assertStringContainsString('NOT NULL constraint failed: type_db_exec_fail.value', $message);
            $this->assertStringContainsString('. SQL: insert into type_db_exec_fail (id, value) values (?, ?)', $message);
        }
    }

    /**
     * @test
     */
    public function it_throws_when_fetch_fails_in_silent_mode()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select 1 as v union all select abs(-9223372036854775808)'
            );

            $this->fail('Expected quick_query() to throw when fetching fails in silent mode.');
        } catch (\RuntimeException $error) {
            $message = $error->getMessage();

            // Which stage reports the overflow depends on the SQLite version:
            // newer versions surface it on the second fetch(), older ones at
            // execute(). Either way it must throw with the driver error, never
            // return the first row as a complete result.
            $this->assertMatchesRegularExpression('/Failed to (fetch|execute) query \[HY000\/1\]: /', $message);
            $this->assertStringContainsString('integer overflow', $message);
            $this->assertStringContainsString('. SQL: select 1 as v union all select abs(-9223372036854775808)', $message);
        }
    }

    /**
     * @test
     */
    public function it_returns_the_full_result_for_a_normal_query_in_silent_mode()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['id' => new \TypeDb\SqlValue\SqlInteger(1)]],
            $connection->quickQuery('select 1 as id')
        );

        $this->assertEquals(
            [
                ['v' => new \TypeDb\SqlValue\SqlInteger(1)],
                ['v' => new \TypeDb\SqlValue\SqlInteger(2)],
            ],
            $connection->quickQuery('select 1 as v union all select 2')
        );
    }

    /**
     * @test
     */
    public function it_throws_when_selected_columns_share_a_name()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select 1 as id, 2 as id'
            );

            $this->fail('Expected quick_query() to throw when selected columns share a name.');
        } catch (\RuntimeException $error) {
            $message = $error->getMessage();

            $this->assertStringContainsString('Failed to interpret query [', $message);
            $this->assertStringContainsString(']: ', $message);
            $this->assertStringContainsString('id', $message);
            $this->assertStringContainsString('. SQL: select 1 as id, 2 as id', $message);
        }
    }

    /**
     * @test
     */
    public function it_throws_when_joined_columns_share_names()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query($connection, 'create table t (id integer, value text)');
        \TypeDb\quick_query($connection, 'create table u (id integer, value text)');
        \TypeDb\quick_query($connection, 'insert into t (id, value) values (?, ?)', [\TypeDb\to_sql(1), \TypeDb\to_sql('a')]);
        \TypeDb\quick_query($connection, 'insert into u (id, value) values (?, ?)', [\TypeDb\to_sql(1), \TypeDb\to_sql('b')]);

        try {
            \TypeDb\quick_query(
                $connection,
                'select t.id, u.id, t.value, u.value from t join u on t.id = u.id'
            );

            $this->fail('Expected quick_query() to throw when joined columns share names.');
        } catch (\RuntimeException $error) {
            $message = $error->getMessage();

            $this->assertStringContainsString('Failed to interpret query [', $message);
            $this->assertStringContainsString(']: ', $message);
            $this->assertStringContainsString('id', $message);
            $this->assertStringContainsString('value', $message);
            $this->assertStringContainsString('. SQL: select t.id, u.id, t.value, u.value from t join u on t.id = u.id', $message);
        }
    }

    /**
     * @test
     */
    public function it_throws_and_writes_nothing_when_binding_unknown_sql_value()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);
        $unknown = new class implements \TypeDb\SqlValue\SqlValue {};

        \TypeDb\quick_query(
            $connection,
            'create table if not exists type_db_unknown ( id int not null, value varchar null )',
            []
        );

        try {
            \TypeDb\quick_query(
                $connection,
                'insert into type_db_unknown (id, value) values (?, ?)',
                [\TypeDb\to_sql(1), $unknown]
            );

            $this->fail('Expected quick_query() to throw when binding an unknown SqlValue.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString($unknown::class, $error->getMessage());
        }

        $this->assertEquals(
            [],
            \TypeDb\quick_query(
                $connection,
                'select id, value from type_db_unknown',
                []
            )
        );
    }

    /**
     * @test
     */
    public function it_returns_distinct_column_names()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'id' => new \TypeDb\SqlValue\SqlInteger(1),
                    'value' => new \TypeDb\SqlValue\SqlInteger(2),
                ],
            ],
            \TypeDb\quick_query($connection, 'select 1 as id, 2 as value')
        );
    }

    /**
     * @test
     */
    public function it_casts_anonymous_float_placeholders_after_numbered_placeholders()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'numbered' => new \TypeDb\SqlValue\SqlInteger(2),
                    'anonymous' => new \TypeDb\SqlValue\SqlFloat(3.5),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select ?2 as numbered, ? as anonymous',
                [\TypeDb\to_sql(1), \TypeDb\to_sql(2), \TypeDb\to_sql(3.5)]
            )
        );
    }

    /**
     * @test
     */
    public function it_casts_anonymous_float_placeholders_before_numbered_placeholders()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'anonymous' => new \TypeDb\SqlValue\SqlFloat(3.5),
                    'numbered' => new \TypeDb\SqlValue\SqlInteger(1),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select ? as anonymous, ?2 as numbered',
                [\TypeDb\to_sql(3.5), \TypeDb\to_sql(1)]
            )
        );
    }

    /**
     * @test
     */
    public function it_numbers_anonymous_placeholders_after_the_largest_numbered_placeholder()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'third' => new \TypeDb\SqlValue\SqlInteger(3),
                    'first' => new \TypeDb\SqlValue\SqlInteger(1),
                    'anonymous' => new \TypeDb\SqlValue\SqlFloat(4.5),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select ?3 as third, ?1 as first, ? as anonymous',
                [
                    \TypeDb\to_sql(1),
                    \TypeDb\to_sql(2),
                    \TypeDb\to_sql(3),
                    \TypeDb\to_sql(4.5),
                ]
            )
        );
    }

    /**
     * @test
     * @dataProvider stringify_fetch_modes
     */
    public function it_maps_each_row_of_a_mixed_type_column_by_its_own_type(bool $stringify)
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, $stringify);

        $result = \TypeDb\quick_query(
            new \TypeDb\Connection($pdo),
            "select 1 as val union all select 'hello' union all select 2.5 union all select 'world'",
        );

        $this->assertEquals(
            [
                ['val' => new \TypeDb\SqlValue\SqlInteger(1)],
                ['val' => new \TypeDb\SqlValue\SqlString('hello')],
                ['val' => new \TypeDb\SqlValue\SqlFloat(2.5)],
                ['val' => new \TypeDb\SqlValue\SqlString('world')],
            ],
            $result
        );
    }

    /**
     * @test
     * @dataProvider stringify_fetch_modes
     */
    public function it_maps_untyped_column_rows_independently_of_row_order(bool $stringify)
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, $stringify);
        $connection = new \TypeDb\Connection($pdo);

        \TypeDb\quick_query($connection, 'create table items (val)');
        \TypeDb\quick_query(
            $connection,
            'insert into items (val) values (?), (?)',
            [\TypeDb\to_sql(42), \TypeDb\to_sql('hello')],
        );

        $forward = \TypeDb\quick_query($connection, 'select val from items order by rowid asc');
        $backward = \TypeDb\quick_query($connection, 'select val from items order by rowid desc');

        $this->assertEquals(
            [
                ['val' => new \TypeDb\SqlValue\SqlInteger(42)],
                ['val' => new \TypeDb\SqlValue\SqlString('hello')],
            ],
            $forward
        );
        $this->assertEquals(array_reverse($forward), $backward);
    }

    /**
     * @test
     */
    public function it_rejects_at_prefixed_named_parameters_on_sqlite()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select @a as r',
                ['@a' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject @-prefixed named parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('@a', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_rejects_dollar_prefixed_named_parameters_on_sqlite()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select $a as r',
                ['$a' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject $-prefixed named parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('$a', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_rejects_unprefixed_key_targeting_at_prefixed_parameter_in_sql()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select @a as r',
                ['a' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject key targeting @-prefixed parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('@a', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_rejects_unprefixed_key_targeting_dollar_prefixed_parameter_in_sql()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select $a as r',
                ['a' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject key targeting $-prefixed parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('$a', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_rejects_colon_prefixed_key_targeting_at_or_dollar_prefixed_parameter_in_sql()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select @a as r',
                [':a' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject colon-prefixed key targeting @a.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('@a', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }

        try {
            \TypeDb\quick_query(
                $connection,
                'select $b as r',
                [':b' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject colon-prefixed key targeting $b.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('$b', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_allows_colon_prefixed_named_parameters_with_prefixed_and_unprefixed_keys()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $withColon = \TypeDb\quick_query(
            $connection,
            'select :a as r',
            [':a' => \TypeDb\to_sql(1.5)]
        );

        $withoutColon = \TypeDb\quick_query(
            $connection,
            'select :a as r',
            ['a' => \TypeDb\to_sql(1.5)]
        );

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            $withColon
        );

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            $withoutColon
        );
    }

    /**
     * @test
     */
    public function it_ignores_at_and_dollar_inside_literals_comments_and_quoted_identifiers()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $literalResult = \TypeDb\quick_query(
            $connection,
            "select '@a' as r, '\$b' as s"
        );

        $commentResult = \TypeDb\quick_query(
            $connection,
            "select 1 as r -- @a\nunion all select 2 /* \$b */"
        );

        $quotedIdResult = \TypeDb\quick_query(
            $connection,
            'select 1 as "@a", 2 as `$b`, 3 as [@c]'
        );

        $literalWithParam = \TypeDb\quick_query(
            $connection,
            "select '@a' as r, :val as v",
            [':val' => \TypeDb\to_sql('hello')]
        );

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlString('@a'),
                    's' => new \TypeDb\SqlValue\SqlString('$b'),
                ],
            ],
            $literalResult
        );

        $this->assertEquals(
            [
                ['r' => new \TypeDb\SqlValue\SqlInteger(1)],
                ['r' => new \TypeDb\SqlValue\SqlInteger(2)],
            ],
            $commentResult
        );

        $this->assertEquals(
            [
                [
                    '@a' => new \TypeDb\SqlValue\SqlInteger(1),
                    '$b' => new \TypeDb\SqlValue\SqlInteger(2),
                    '@c' => new \TypeDb\SqlValue\SqlInteger(3),
                ],
            ],
            $quotedIdResult
        );

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlString('@a'),
                    'v' => new \TypeDb\SqlValue\SqlString('hello'),
                ],
            ],
            $literalWithParam
        );
    }

    /**
     * @test
     */
    public function it_casts_float_values_bound_to_non_ascii_named_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['res' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :café as res',
                [':café' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [['res' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :café as res',
                ['café' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(2.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :alpha_β as r',
                [':alpha_β' => \TypeDb\to_sql(2.5)]
            )
        );

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlString('test')]],
            \TypeDb\quick_query(
                $connection,
                'select :café as r',
                [':café' => \TypeDb\to_sql('test')]
            )
        );
    }

    /**
     * @test
     */
    public function it_casts_float_values_bound_to_non_ascii_named_parameters_under_c_locale()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);
        $previous_locale = \setlocale(\LC_ALL, '0');

        try {
            \setlocale(\LC_ALL, 'C');

            $this->assertEquals(
                [['res' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
                \TypeDb\quick_query(
                    $connection,
                    'select :café as res',
                    [':café' => \TypeDb\to_sql(1.5)]
                )
            );

            $this->assertEquals(
                [['res' => new \TypeDb\SqlValue\SqlFloat(2.5)]],
                \TypeDb\quick_query(
                    $connection,
                    'select :café as res',
                    ['café' => \TypeDb\to_sql(2.5)]
                )
            );

            $this->assertEquals(
                [['r' => new \TypeDb\SqlValue\SqlFloat(3.5)]],
                \TypeDb\quick_query(
                    $connection,
                    'select :π as r',
                    [':π' => \TypeDb\to_sql(3.5)]
                )
            );

            $this->assertEquals(
                [['r' => new \TypeDb\SqlValue\SqlFloat(4.5)]],
                \TypeDb\quick_query(
                    $connection,
                    'select :über as r',
                    [':über' => \TypeDb\to_sql(4.5)]
                )
            );
        } finally {
            \setlocale(\LC_ALL, $previous_locale);
        }
    }

    /**
     * @test
     */
    public function it_rejects_non_ascii_at_prefixed_named_parameters_on_sqlite()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select @über as r',
                ['über' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject @-prefixed non-ASCII named parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('@über', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_rejects_non_ascii_dollar_prefixed_named_parameters_on_sqlite()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select $π as r',
                ['π' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject $-prefixed non-ASCII named parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('$π', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_leaves_non_ascii_literals_comments_and_quoted_identifiers_untouched()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlString(':café'),
                    'v' => new \TypeDb\SqlValue\SqlFloat(1.5),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                "select ':café' as r, :val as v",
                [':val' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [
                ['r' => new \TypeDb\SqlValue\SqlInteger(1)],
                ['r' => new \TypeDb\SqlValue\SqlInteger(2)],
            ],
            \TypeDb\quick_query(
                $connection,
                "select 1 as r -- :café\nunion all select 2 /* :über */"
            )
        );

        $this->assertEquals(
            [
                [
                    'café' => new \TypeDb\SqlValue\SqlInteger(1),
                    'über' => new \TypeDb\SqlValue\SqlInteger(2),
                    'π' => new \TypeDb\SqlValue\SqlInteger(3),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select 1 as "café", 2 as [über], 3 as π'
            )
        );
    }

    /**
     * @test
     */
    public function it_casts_float_values_bound_to_named_parameters_containing_dollar()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['res' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :a$b as res',
                [':a$b' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [['res' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :a$b as res',
                ['a$b' => \TypeDb\to_sql(1.5)]
            )
        );
    }

    /**
     * @test
     */
    public function it_does_not_treat_dollar_inside_colon_named_parameters_as_a_dollar_prefix()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'res' => new \TypeDb\SqlValue\SqlString('ok'),
                    'other' => new \TypeDb\SqlValue\SqlString('test'),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select :a$b as res, :b as other',
                [
                    ':a$b' => \TypeDb\to_sql('ok'),
                    'b' => \TypeDb\to_sql('test'),
                ]
            )
        );
    }

    /**
     * @test
     */
    public function it_still_rejects_independent_dollar_prefixed_parameters_beside_colon_dollar_identifiers()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select $b as r',
                ['b' => \TypeDb\to_sql('test')]
            );

            $this->fail('Expected quick_query() to reject independent $-prefixed parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('$b', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_leaves_dollar_inside_literals_comments_and_quoted_identifiers_untouched()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlString(':a$b'),
                    'v' => new \TypeDb\SqlValue\SqlFloat(1.5),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                "select ':a\$b' as r, :val as v",
                [':val' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlInteger(1),
                    's' => new \TypeDb\SqlValue\SqlInteger(2),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                "select 1 as r -- :a\$b\n, 2 as s /* :item\$price */"
            )
        );

        $this->assertEquals(
            [
                [
                    'a$b' => new \TypeDb\SqlValue\SqlInteger(1),
                    'item$price' => new \TypeDb\SqlValue\SqlInteger(2),
                    'foo$1' => new \TypeDb\SqlValue\SqlInteger(3),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select 1 as "a$b", 2 as [item$price], 3 as `foo$1`'
            )
        );
    }

    /**
     * @test
     */
    public function it_casts_float_values_bound_to_namespace_named_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :ns::param as r',
                [':ns::param' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :ns::param as r',
                ['ns::param' => \TypeDb\to_sql(1.5)]
            )
        );
    }

    /**
     * @test
     */
    public function it_casts_float_values_bound_to_multi_namespace_named_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :a::b::c as r',
                [':a::b::c' => \TypeDb\to_sql(1.5)]
            )
        );
    }

    /**
     * @test
     */
    public function it_rejects_at_and_dollar_prefixed_namespace_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select @ns::param as r',
                ['ns::param' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject @-prefixed namespace parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('@ns::param', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }

        try {
            \TypeDb\quick_query(
                $connection,
                'select $ns::param as r',
                ['ns::param' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject $-prefixed namespace parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('$ns::param', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_leaves_namespace_parameters_inside_literals_comments_and_quoted_identifiers_untouched()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlString(':ns::param'),
                    'v' => new \TypeDb\SqlValue\SqlFloat(1.5),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                "select ':ns::param' as r, :val as v",
                [':val' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlInteger(1),
                    's' => new \TypeDb\SqlValue\SqlInteger(2),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                "select 1 as r -- :ns::param\n, 2 as s /* :pkg::sub::var */"
            )
        );

        $this->assertEquals(
            [
                [
                    'ns::param' => new \TypeDb\SqlValue\SqlInteger(1),
                    'pkg::var' => new \TypeDb\SqlValue\SqlInteger(2),
                    'a::b' => new \TypeDb\SqlValue\SqlInteger(3),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select 1 as "ns::param", 2 as [pkg::var], 3 as `a::b`'
            )
        );
    }

    /**
     * @test
     */
    public function it_casts_float_values_bound_to_array_index_named_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :arr(key) as r',
                [':arr(key)' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :arr(key) as r',
                ['arr(key)' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(2.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :arr(1) as r',
                [':arr(1)' => \TypeDb\to_sql(2.5)]
            )
        );
    }

    /**
     * @test
     */
    public function it_casts_float_values_bound_to_nested_and_namespaced_array_index_named_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :ns::arr(key) as r',
                [':ns::arr(key)' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [['r' => new \TypeDb\SqlValue\SqlFloat(2.5)]],
            \TypeDb\quick_query(
                $connection,
                'select :ns::arr(key::sub) as r',
                [':ns::arr(key::sub)' => \TypeDb\to_sql(2.5)]
            )
        );
    }

    /**
     * @test
     */
    public function it_rejects_at_and_dollar_prefixed_array_index_parameters()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select @arr(key) as r',
                ['arr(key)' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject @-prefixed array parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('@arr(key)', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }

        try {
            \TypeDb\quick_query(
                $connection,
                'select $arr(key) as r',
                ['arr(key)' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject $-prefixed array parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('$arr(key)', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }

        try {
            \TypeDb\quick_query(
                $connection,
                'select @ns::arr(key) as r',
                ['ns::arr(key)' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject @-prefixed namespace array parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('@ns::arr(key)', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }

        try {
            \TypeDb\quick_query(
                $connection,
                'select $ns::arr(key) as r',
                ['ns::arr(key)' => \TypeDb\to_sql(1.5)]
            );

            $this->fail('Expected quick_query() to reject $-prefixed namespace array parameter.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('$ns::arr(key)', $error->getMessage());
            $this->assertStringContainsString(':', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_leaves_array_index_parameters_inside_literals_comments_and_quoted_identifiers_untouched()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlString(':arr(key)'),
                    'v' => new \TypeDb\SqlValue\SqlFloat(1.5),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                "select ':arr(key)' as r, :val as v",
                [':val' => \TypeDb\to_sql(1.5)]
            )
        );

        $this->assertEquals(
            [
                [
                    'r' => new \TypeDb\SqlValue\SqlInteger(1),
                    's' => new \TypeDb\SqlValue\SqlInteger(2),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                "select 1 as r -- :arr(key)\n, 2 as s /* :ns::arr(key) */"
            )
        );

        $this->assertEquals(
            [
                [
                    'arr(key)' => new \TypeDb\SqlValue\SqlInteger(1),
                    'pkg(var)' => new \TypeDb\SqlValue\SqlInteger(2),
                    'a(b)' => new \TypeDb\SqlValue\SqlInteger(3),
                ],
            ],
            \TypeDb\quick_query(
                $connection,
                'select 1 as "arr(key)", 2 as [pkg(var)], 3 as `a(b)`'
            )
        );
    }

    /**
     * @test
     */
    public function it_restores_unaliased_float_column_names_under_pdo_attr_case_lower()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_CASE, \PDO::CASE_LOWER);
        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['?' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query($connection, 'select ?', [\TypeDb\to_sql(1.5)])
        );

        $this->assertEquals(
            [[':v' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query($connection, 'select :v', [':v' => \TypeDb\to_sql(1.5)])
        );

        $this->assertEquals(
            [[':param' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query($connection, 'select :PARAM', [':PARAM' => \TypeDb\to_sql(1.5)])
        );

        $this->assertEquals(
            [[':otherparam' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query($connection, 'select :otherParam', [':otherParam' => \TypeDb\to_sql(1.5)])
        );
    }

    /**
     * @test
     */
    public function it_restores_unaliased_float_column_names_under_pdo_attr_case_upper()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_CASE, \PDO::CASE_UPPER);
        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [['?' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query($connection, 'select ?', [\TypeDb\to_sql(1.5)])
        );

        $this->assertEquals(
            [[':PARAM' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query($connection, 'select :param', [':param' => \TypeDb\to_sql(1.5)])
        );

        $this->assertEquals(
            [[':OTHERPARAM' => new \TypeDb\SqlValue\SqlFloat(1.5)]],
            \TypeDb\quick_query($connection, 'select :otherParam', [':otherParam' => \TypeDb\to_sql(1.5)])
        );
    }

    /**
     * @test
     */
    public function it_throws_when_unaliased_float_columns_share_a_name_under_pdo_attr_case_lower()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_CASE, \PDO::CASE_LOWER);
        $connection = new \TypeDb\Connection($pdo);

        try {
            \TypeDb\quick_query(
                $connection,
                'select ?, ?',
                [\TypeDb\to_sql(1.5), \TypeDb\to_sql(2.5)]
            );

            $this->fail('Expected quick_query() to throw when unaliased float columns share a name.');
        } catch (\RuntimeException $error) {
            $message = $error->getMessage();

            $this->assertStringContainsString('Failed to interpret query [', $message);
            $this->assertStringContainsString(']: ', $message);
            $this->assertStringContainsString('?', $message);
            $this->assertStringContainsString('. SQL: select ?, ?', $message);
        }
    }

    /**
     * @test
     */
    public function it_throws_when_unaliased_named_columns_collide_by_case_under_pdo_attr_case_lower()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_CASE, \PDO::CASE_LOWER);
        $connection = new \TypeDb\Connection($pdo);

        // Mixed int + float collision
        try {
            \TypeDb\quick_query(
                $connection,
                'select :param, :PARAM',
                [':param' => \TypeDb\to_sql(1), ':PARAM' => \TypeDb\to_sql(2.5)]
            );
            $this->fail('Expected quick_query() to throw on duplicate column names.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Duplicate column names in result set: :param', $error->getMessage());
        }

        // Float + float collision
        try {
            \TypeDb\quick_query(
                $connection,
                'select :param, :PARAM',
                [':param' => \TypeDb\to_sql(1.5), ':PARAM' => \TypeDb\to_sql(2.5)]
            );
            $this->fail('Expected quick_query() to throw on duplicate column names.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Duplicate column names in result set: :param', $error->getMessage());
        }
    }

    /**
     * @test
     */
    public function it_throws_when_unaliased_named_columns_collide_by_case_under_pdo_attr_case_upper()
    {
        try {
            $pdo = new \PDO('sqlite::memory:');
        } catch (\PDOException $error) {
            $this->markTestSkipped($error->getMessage());
        }

        $pdo->setAttribute(\PDO::ATTR_CASE, \PDO::CASE_UPPER);
        $connection = new \TypeDb\Connection($pdo);

        // Mixed float + int collision
        try {
            \TypeDb\quick_query(
                $connection,
                'select :param, :PARAM',
                [':param' => \TypeDb\to_sql(1.5), ':PARAM' => \TypeDb\to_sql(2)]
            );
            $this->fail('Expected quick_query() to throw on duplicate column names.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Duplicate column names in result set: :PARAM', $error->getMessage());
        }

        // Float + float collision
        try {
            \TypeDb\quick_query(
                $connection,
                'select :param, :PARAM',
                [':param' => \TypeDb\to_sql(1.5), ':PARAM' => \TypeDb\to_sql(2.5)]
            );
            $this->fail('Expected quick_query() to throw on duplicate column names.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Duplicate column names in result set: :PARAM', $error->getMessage());
        }
    }

    /**
     * @test
     * @dataProvider stringify_fetch_modes
     */
    public function it_maps_sqlite_boolean_values(bool $stringify)
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, $stringify);

        $this->assertEquals(
            [[
                't' => new \TypeDb\SqlValue\SqlInteger(1),
                'f' => new \TypeDb\SqlValue\SqlInteger(0),
                'n' => new \TypeDb\SqlValue\SqlNull(),
                'i' => new \TypeDb\SqlValue\SqlInteger(7),
                's' => new \TypeDb\SqlValue\SqlString('text'),
            ]],
            (new \TypeDb\Connection($pdo))->quickQuery("select true as t, false as f, null as n, 7 as i, 'text' as s")
        );
    }

    /**
     * @test
     * @dataProvider stringify_fetch_modes
     */
    public function it_maps_postgresql_boolean_values(bool $stringify)
    {
        $dsn = getenv('TYPEDB_PGSQL_DSN');
        if (!is_string($dsn) || $dsn === '') {
            $this->markTestSkipped('TYPEDB_PGSQL_DSN is not set.');
        }

        $pdo = new \PDO($dsn);
        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, $stringify);
        $connection = new \TypeDb\Connection($pdo);

        $this->assertEquals(
            [[
                't' => new \TypeDb\SqlValue\SqlInteger(1),
                'f' => new \TypeDb\SqlValue\SqlInteger(0),
                'n' => new \TypeDb\SqlValue\SqlNull(),
                'i' => new \TypeDb\SqlValue\SqlInteger(7),
                's' => new \TypeDb\SqlValue\SqlString('text'),
            ]],
            $connection->quickQuery("select true as t, false as f, null::boolean as n, 7 as i, 'text'::text as s")
        );

        $connection->quickQuery('create temp table type_db_booleans (id int, b boolean)');
        $connection->quickQuery('insert into type_db_booleans values (1, true), (2, false), (3, null)');

        $this->assertEquals(
            [
                ['id' => new \TypeDb\SqlValue\SqlInteger(1), 'b' => new \TypeDb\SqlValue\SqlInteger(1)],
                ['id' => new \TypeDb\SqlValue\SqlInteger(2), 'b' => new \TypeDb\SqlValue\SqlInteger(0)],
                ['id' => new \TypeDb\SqlValue\SqlInteger(3), 'b' => new \TypeDb\SqlValue\SqlNull()],
            ],
            $connection->quickQuery('select id, b from type_db_booleans order by id')
        );
    }

    /**
     * Runs against PostgreSQL only when TYPEDB_PGSQL_DSN is set, e.g.
     * `pgsql:host=127.0.0.1;port=5432;dbname=postgres;user=postgres;password=...`.
     *
     * @test
     */
    public function it_returns_no_rows_for_postgresql_dml_without_returning()
    {
        $dsn = getenv('TYPEDB_PGSQL_DSN');
        if (!is_string($dsn) || $dsn === '') {
            $this->markTestSkipped('TYPEDB_PGSQL_DSN is not set.');
        }

        $connection = new \TypeDb\Connection(new \PDO($dsn));
        $connection->quickQuery('create temp table r (x int)');

        $this->assertSame(
            [],
            $connection->quickQuery('insert into r values (?), (?)', [\TypeDb\to_sql(1), \TypeDb\to_sql(2)])
        );
        $this->assertSame([], $connection->quickQuery('update r set x = x + 1'));
        $this->assertSame([], $connection->quickQuery('delete from r'));
    }

    /**
     * Runs against PostgreSQL only when TYPEDB_PGSQL_DSN is set.
     *
     * @test
     * @dataProvider stringify_fetch_modes
     */
    public function it_maps_postgresql_numeric_columns(bool $stringify)
    {
        $dsn = getenv('TYPEDB_PGSQL_DSN');
        if (!is_string($dsn) || $dsn === '') {
            $this->markTestSkipped('TYPEDB_PGSQL_DSN is not set.');
        }

        $pdo = new \PDO($dsn);
        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, $stringify);

        $this->assertEquals(
            [[
                'a' => new \TypeDb\SqlValue\SqlInteger(1),
                'b' => new \TypeDb\SqlValue\SqlInteger(2),
                'c' => new \TypeDb\SqlValue\SqlInteger(3),
                'd' => new \TypeDb\SqlValue\SqlFloat(1.5),
                'e' => new \TypeDb\SqlValue\SqlFloat(0.1),
                'f' => new \TypeDb\SqlValue\SqlFloat(-INF),
                'g' => new \TypeDb\SqlValue\SqlString('1.50'),
            ]],
            (new \TypeDb\Connection($pdo))->quickQuery(
                "select 1::int2 as a, 2::int4 as b, 3::int8 as c, 1.5::float4 as d, 0.1::float8 as e, '-Infinity'::float8 as f, 1.50::numeric as g"
            )
        );
    }

    /**
     * Runs against MySQL only when TYPEDB_MYSQL_DSN is set, e.g.
     * `mysql:host=127.0.0.1;port=3306;dbname=test;user=root;password=...`.
     *
     * @test
     * @dataProvider stringify_fetch_modes
     */
    public function it_maps_mysql_numeric_columns(bool $stringify)
    {
        $dsn = getenv('TYPEDB_MYSQL_DSN');
        if (!is_string($dsn) || $dsn === '') {
            $this->markTestSkipped('TYPEDB_MYSQL_DSN is not set.');
        }

        $pdo = new \PDO($dsn);
        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, $stringify);
        $connection = new \TypeDb\Connection($pdo);
        $connection->quickQuery(
            'create temporary table type_db_mysql_numbers (t tinyint, sm smallint, m mediumint, i int, bi bigint, f float, d double, de decimal(5,2))'
        );
        $connection->quickQuery('insert into type_db_mysql_numbers values (1, 2, 3, 4, 5, 1.5, 2.5, 3.25)');

        $this->assertEquals(
            [[
                't' => new \TypeDb\SqlValue\SqlInteger(1),
                'sm' => new \TypeDb\SqlValue\SqlInteger(2),
                'm' => new \TypeDb\SqlValue\SqlInteger(3),
                'i' => new \TypeDb\SqlValue\SqlInteger(4),
                'bi' => new \TypeDb\SqlValue\SqlInteger(5),
                'f' => new \TypeDb\SqlValue\SqlFloat(1.5),
                'd' => new \TypeDb\SqlValue\SqlFloat(2.5),
                'de' => new \TypeDb\SqlValue\SqlString('3.25'),
            ]],
            $connection->quickQuery('select t, sm, m, i, bi, f, d, de from type_db_mysql_numbers')
        );
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function stringify_fetch_modes(): array
    {
        return [
            'native fetches' => [false],
            'stringified fetches' => [true],
        ];
    }
}
