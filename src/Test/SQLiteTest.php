<?php

declare(strict_types=1);

namespace aportela\DatabaseWrapper\Test;

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . "vendor" . DIRECTORY_SEPARATOR . "autoload.php";

#[\PHPUnit\Framework\Attributes\RequiresPhpExtension('pdo_sqlite')]
final class SQLiteTest extends \PHPUnit\Framework\TestCase
{
    private static \aportela\DatabaseWrapper\DB $db;

    private static string $databasePath;

    private static string $upgradeSchemaPath;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$databasePath = tempnam(sys_get_temp_dir(), 'sqlite');
        self::$upgradeSchemaPath = tempnam(sys_get_temp_dir(), 'sql');
        $upgradeSchema = "
            <?php
                return
                (
                    array
                    (
                        1 => array
                        (
                            \" CREATE TABLE IF NOT EXISTS TABLEV1 (id INTEGER PRIMARY KEY); \",
                            \" INSERT INTO TABLEV1 VALUES (1); \"
                        ),
                        2 => array
                        (
                            \" CREATE TABLE IF NOT EXISTS TABLEV2 (id INTEGER PRIMARY KEY); \",
                            \" INSERT INTO TABLEV2 VALUES (-1); \"
                        )
                    )
                );
        ";
        file_put_contents(self::$upgradeSchemaPath, trim($upgradeSchema));
        // main object
        self::$db = new \aportela\DatabaseWrapper\DB(
            new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(
                self::$databasePath,
                [
                    // Turn off persistent connections
                    \PDO::ATTR_PERSISTENT => false,
                    // Enable exceptions
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    // Emulate prepared statements
                    \PDO::ATTR_EMULATE_PREPARES => true,
                    // Set default fetch mode to array
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ],
                \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter::FLAGS_PRAGMA_JOURNAL_WAL | \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter::FLAGS_PRAGMA_FOREIGN_KEYS_ON,
                self::$upgradeSchemaPath
            ),
            new \Psr\Log\NullLogger()
        );
    }

    /**
     * Initialize the test case
     * Called for every defined test
     */
    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * Clean up the test case, called for every defined test
     */
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        if (file_exists(self::$databasePath)) {
            unlink(self::$databasePath);
        }
    }

    public function testInstall(): void
    {
        // check if the database is already installed (install scheme with version table already exists)
        if (!self::$db->isSchemaInstalled()) {
            $this->assertTrue(self::$db->installSchema());
        } else {
            $this->fail('Schema already installed');
        }
    }

    public function testInstallSchemaRecoversFromPartialInstall(): void
    {
        $db = new \aportela\DatabaseWrapper\DB(
            new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(":memory:"),
            new \Psr\Log\NullLogger()
        );
        $db->exec(' CREATE TABLE "VERSION" (release_number INTEGER NOT NULL, release_date STRING NOT NULL, PRIMARY KEY("release_number")) ');
        $this->assertFalse($db->isSchemaInstalled());
        $this->assertTrue($db->installSchema());
        $this->assertTrue($db->isSchemaInstalled());
        $this->assertEquals(0, $db->getCurrentSchemaVersion());
        // installing an already installed schema must be idempotent
        $this->assertTrue($db->installSchema());
        $this->assertEquals(0, $db->getCurrentSchemaVersion());
    }

    public function testUpgradeSchema(): void
    {
        if (self::$db->isSchemaInstalled()) {
            $this->assertEquals(0, self::$db->getCurrentSchemaVersion());
            $this->assertEquals(2, self::$db->getUpgradeSchemaVersion());
            $this->assertEquals(2, self::$db->upgradeSchema(true));
        } else {
            $this->fail('Schema not installed');
        }
    }

    public function testUpgradeSchemaRollsBackOnFailure(): void
    {
        $upgradeSchemaPath = tempnam(sys_get_temp_dir(), 'sql');
        $upgradeSchema = '
            <?php
                return array(
                    1 => array(" CREATE TABLE T1 (id INTEGER PRIMARY KEY); "),
                    2 => array(" CREATE TABLE T1 (id INTEGER PRIMARY KEY); ")
                );
        ';
        file_put_contents($upgradeSchemaPath, trim($upgradeSchema));
        try {
            $db = new \aportela\DatabaseWrapper\DB(
                new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(":memory:", [], 0, $upgradeSchemaPath),
                new \Psr\Log\NullLogger()
            );
            $this->assertTrue($db->installSchema());
            $this->assertSame(-1, $db->upgradeSchema(false));
            $this->assertSame(0, $db->getCurrentSchemaVersion());
            $rows = $db->query(" SELECT COUNT(*) AS table_count FROM sqlite_master WHERE type='table' AND name='T1'; ");
            $this->assertEquals(0, $rows[0]->table_count ?? null);
        } finally {
            unlink($upgradeSchemaPath);
        }
    }

    public function testUpgradeSchemaAppliesVersionsInOrderAndSkipsWhenUpToDate(): void
    {
        $upgradeSchemaPath = tempnam(sys_get_temp_dir(), 'sql');
        $upgradeSchema = '
            <?php
                return array(
                    2 => array(" INSERT INTO T1 (id) VALUES (1); "),
                    1 => array(" CREATE TABLE T1 (id INTEGER PRIMARY KEY); ")
                );
        ';
        file_put_contents($upgradeSchemaPath, trim($upgradeSchema));
        try {
            $db = new \aportela\DatabaseWrapper\DB(
                new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(":memory:", [], 0, $upgradeSchemaPath),
                new \Psr\Log\NullLogger()
            );
            $this->assertTrue($db->installSchema());
            $this->assertSame(2, $db->upgradeSchema(false));
            $this->assertSame(2, $db->getCurrentSchemaVersion());
            $rows = $db->query(" SELECT id FROM T1; ");
            $this->assertCount(1, $rows);
            // no pending versions: must return current version without attempting a SQLite backup (would fail on :memory:)
            $this->assertSame(2, $db->upgradeSchema(true));
        } finally {
            unlink($upgradeSchemaPath);
        }
    }

    public function testExecWithAffectedRows(): void
    {
        $this->assertEquals(1, self::$db->exec(" UPDATE TABLEV2 SET id = 0 WHERE id = -1 "));
    }

    public function testExecWithoutAffectedRows(): void
    {
        $this->assertEquals(0, self::$db->exec(" UPDATE TABLEV2 SET id = -2 WHERE id = -1 "));
    }

    public function testExecute(): void
    {
        $this->assertTrue(self::$db->execute(" INSERT INTO TABLEV2 (id) VALUES(:id)", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 1)]));
    }

    public function testExistentRow(): void
    {
        $rows = self::$db->query(" SELECT id FROM TABLEV1 WHERE id = :id ", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 1)]);
        $this->assertCount(1, $rows);
        $this->assertEquals(1, $rows[0]->id ?? null);
    }

    public function testGetMultipleRows(): void
    {
        $this->assertEquals(1, self::$db->execute(" INSERT INTO TABLEV1 (id) VALUES(:id)", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 2)]));
        $rows = self::$db->query(" SELECT id FROM TABLEV1 ", []);
        $this->assertCount(2, $rows);
        $this->assertEquals(1, $rows[0]->id ?? null);
        $this->assertEquals(2, $rows[1]->id ?? null);
    }

    public function testGetMultipleRowsWithAfterQueryFunction(): void
    {
        $this->assertEquals(1, self::$db->execute(" INSERT INTO TABLEV1 (id) VALUES(:id)", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 3)]));
        $afterQueryFunction = function (array $rows): void {
            array_map(
                function ($item) {
                    if (is_object($item) && isset($item->id) && is_numeric($item->id) && isset($item->negativeId)) {
                        $item->id = intval($item->id);
                        $item->negativeId = $item->id * -1;
                    }

                    return ($item);
                },
                $rows
            );
        };
        $rows = self::$db->query(" SELECT id, id as negativeId FROM TABLEV1 ", [], $afterQueryFunction);
        $this->assertCount(3, $rows);
        $this->assertEquals(1, $rows[0]->id ?? null);
        $this->assertEquals(2, $rows[1]->id ?? null);
        $this->assertEquals(3, $rows[2]->id ?? null);
        $this->assertEquals(-1, $rows[0]->negativeId ?? null);
        $this->assertEquals(-2, $rows[1]->negativeId ?? null);
        $this->assertEquals(-3, $rows[2]->negativeId ?? null);
    }

    public function testAfterQueryFunctionCanReplaceAndFilterRows(): void
    {
        $db = new \aportela\DatabaseWrapper\DB(
            new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(":memory:"),
            new \Psr\Log\NullLogger()
        );
        $db->exec(" CREATE TABLE T1 (id INTEGER PRIMARY KEY); ");
        $db->exec(" INSERT INTO T1 (id) VALUES (1), (2), (3); ");
        $filterCallback = static function (array $rows): array {
            $filtered = [];
            foreach ($rows as $row) {
                if (is_object($row) && isset($row->id) && is_numeric($row->id) && intval($row->id) >= 2) {
                    $stdRow = new \stdClass();
                    $stdRow->id = $row->id;
                    $stdRow->customField = intval($row->id) * 10;
                    $filtered[] = $stdRow;
                }
            }

            return ($filtered);
        };
        $rows = $db->query(" SELECT id FROM T1 ORDER BY id ASC ", [], $filterCallback);
        $this->assertCount(2, $rows);
        $this->assertEquals(2, $rows[0]->id ?? null);
        $this->assertEquals(20, $rows[0]->customField ?? null);
        $this->assertEquals(3, $rows[1]->id ?? null);
        $this->assertEquals(30, $rows[1]->customField ?? null);

        // void callbacks keep in-place object mutations (backward compatible)
        $voidCallback = static function (array $rows): void {
            foreach ($rows as $row) {
                if (is_object($row) && isset($row->id) && is_numeric($row->id)) {
                    $row->id = intval($row->id) * -1;
                }
            }
        };
        $rows = $db->query(" SELECT id FROM T1 ORDER BY id ASC ", [], $voidCallback);
        $this->assertCount(3, $rows);
        $this->assertEquals(-1, $rows[0]->id ?? null);
    }

    public function testAfterQueryFunctionExceptionsAreNotWrapped(): void
    {
        $db = new \aportela\DatabaseWrapper\DB(
            new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(":memory:"),
            new \Psr\Log\NullLogger()
        );
        $callback = static function (array $rows): array {
            throw new \RuntimeException("callback failure");
        };
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("callback failure");
        $db->query(" SELECT 1 AS id ", [], $callback);
    }

    public function testInTransactionWithTransaction(): void
    {
        if (self::$db->beginTransaction()) {
            $inTransaction = self::$db->inTransaction();
            if (self::$db->commit()) {
                $this->assertTrue($inTransaction);
            } else {
                $this->fail('commit failed');
            }
        } else {
            $this->fail('begin transaction failed');
        }
    }

    public function testInTransactionWithoutTransaction(): void
    {
        $this->assertFalse(self::$db->inTransaction());
    }

    public function testCommitTransaction(): void
    {
        if (self::$db->beginTransaction()) {
            $this->assertEquals(1, self::$db->execute(" INSERT INTO TABLEV2 (id) VALUES(:id)", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 2)]));
            if (self::$db->commit()) {
                $rows = self::$db->query(" SELECT id FROM TABLEV2 WHERE id = :id ", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 2)]);
                $this->assertCount(1, $rows);
                $this->assertEquals(2, $rows[0]->id ?? null);
            } else {
                $this->fail('commit failed');
            }
        } else {
            $this->fail('begin transaction failed');
        }
    }

    public function testRollbackTransaction(): void
    {
        if (self::$db->beginTransaction()) {
            $this->assertEquals(1, self::$db->execute(" INSERT INTO TABLEV2 (id) VALUES(:id)", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 3)]));
            if (self::$db->rollBack()) {
                $rows = self::$db->query(" SELECT id FROM TABLEV2 WHERE id = :id ", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 3)]);
                $this->assertCount(0, $rows);
            } else {
                $this->fail('rollBack failed');
            }
        } else {
            $this->fail('begin transaction failed');
        }
    }

    public function testBackupOnOriginalPath(): void
    {
        $backupFile = self::$db->backup();
        $this->assertNotEmpty($backupFile);
        $this->assertFileExists($backupFile);
    }

    public function testBackupOnCustomPath(): void
    {
        $backupFile = self::$db->backup(sys_get_temp_dir());
        $this->assertNotEmpty($backupFile);
        $this->assertFileExists($backupFile);
    }

    public function testBackupOnInvalidCustomPath(): void
    {
        $this->expectException(\aportela\DatabaseWrapper\Exception\DBException::class);
        $this->expectExceptionCode(\aportela\DatabaseWrapper\Exception\DBExceptionCode::INVALID_BACKUP_PATH->value);
        self::$db->backup(sys_get_temp_dir() . uniqid() . DIRECTORY_SEPARATOR . uniqid() . DIRECTORY_SEPARATOR . uniqid() . DIRECTORY_SEPARATOR);
    }

    public function testExceptionModeForcedOnQuery(): void
    {
        $db = new \aportela\DatabaseWrapper\DB(
            new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(
                ":memory:",
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT,
                    \PDO::ATTR_EMULATE_PREPARES => true,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ]
            ),
            new \Psr\Log\NullLogger()
        );
        $this->expectException(\aportela\DatabaseWrapper\Exception\DBException::class);
        $this->expectExceptionCode(\aportela\DatabaseWrapper\Exception\DBExceptionCode::QUERY->value);
        $db->query(" SELECT * FROM non_existent_table ");
    }

    public function testExceptionModeForcedOnExecute(): void
    {
        $db = new \aportela\DatabaseWrapper\DB(
            new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(
                ":memory:",
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT,
                    \PDO::ATTR_EMULATE_PREPARES => true,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ]
            ),
            new \Psr\Log\NullLogger()
        );
        $this->expectException(\aportela\DatabaseWrapper\Exception\DBException::class);
        $this->expectExceptionCode(\aportela\DatabaseWrapper\Exception\DBExceptionCode::EXECUTE->value);
        $db->execute(" INSERT INTO non_existent_table (id) VALUES (:id) ", [new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 1)]);
    }

    public function testParseQueryForLogging(): void
    {
        $logger = new class extends \Psr\Log\AbstractLogger {
            /** @var array<int, array{level: mixed, message: string, context: array<mixed>}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ["level" => $level, "message" => (string) $message, "context" => $context];
            }
        };
        $db = new \aportela\DatabaseWrapper\DB(
            new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(":memory:"),
            $logger
        );
        $db->query(
            " SELECT :id AS a, :id2 AS b, :text AS c, :nullable AS d ",
            [
                new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 1),
                new \aportela\DatabaseWrapper\Param\IntegerParam(":id2", 2),
                new \aportela\DatabaseWrapper\Param\StringParam(":text", "O'Brien :id2"),
                new \aportela\DatabaseWrapper\Param\NullParam(":nullable"),
            ]
        );
        $sql = null;
        foreach ($logger->records as $record) {
            if ($record["message"] === "DatabaseWrapper::query") {
                $sql = $record["context"]["SQL"] ?? null;
            }
        }

        $this->assertSame("SELECT 1 AS a, 2 AS b, 'O''Brien :id2' AS c, NULL AS d", $sql);
    }

    public function testGetAdapterType(): void
    {
        $this->assertEquals(self::$db->getAdapterType(), \aportela\DatabaseWrapper\Adapter\AdapterType::PDO_SQLite);
    }

    // this needs to be the final test
    public function testCloseAtEnd(): void
    {
        $this->expectNotToPerformAssertions();
        self::$db->close();
    }
}
