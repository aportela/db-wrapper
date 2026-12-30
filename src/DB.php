<?php

declare(strict_types=1);

namespace aportela\DatabaseWrapper;

final readonly class DB
{
    public function __construct(private \aportela\DatabaseWrapper\Adapter\InterfaceAdapter $interfaceAdapter, private \Psr\Log\LoggerInterface $logger)
    {
        $this->logger->debug("DatabaseWrapper::__construct");
    }

    public function __destruct()
    {
        $this->logger->debug("DatabaseWrapper::__destruct");
    }

    public function inTransaction(): bool
    {
        $this->logger->debug("DatabaseWrapper::inTransaction");
        $activeTransaction = false;
        try {
            $activeTransaction = $this->interfaceAdapter->inTransaction();
        } catch (\aportela\DatabaseWrapper\Exception\DBException $dBException) {
            $this->logger->error("DatabaseWrapper::inTransaction FAILED");
            throw $dBException;
        }

        return ($activeTransaction);
    }

    public function beginTransaction(): bool
    {
        $this->logger->debug("DatabaseWrapper::beginTransaction");
        $success = false;
        try {
            $success = $this->interfaceAdapter->beginTransaction();
        } catch (\aportela\DatabaseWrapper\Exception\DBException $dBException) {
            $this->logger->error("DatabaseWrapper::beginTransaction FAILED");
            throw $dBException;
        }

        return ($success);
    }

    public function commit(): bool
    {
        $this->logger->debug("DatabaseWrapper::commit");
        $success = false;
        try {
            $success = $this->interfaceAdapter->commit();
        } catch (\aportela\DatabaseWrapper\Exception\DBException $dBException) {
            $this->logger->error("DatabaseWrapper::commit FAILED");
            throw $dBException;
        }

        return ($success);
    }

    public function rollBack(): bool
    {
        $this->logger->debug("DatabaseWrapper::rollBack");
        $success = false;
        try {
            $success = $this->interfaceAdapter->rollBack();
        } catch (\aportela\DatabaseWrapper\Exception\DBException $dBException) {
            $this->logger->error("DatabaseWrapper::rollBack FAILED");
            throw $dBException;
        }

        return ($success);
    }

    /**
     * @param array<mixed> $params
     */
    private function parseQuery(string $query, array $params = []): string
    {
        if ($params !== []) {
            $replacements = [];
            foreach ($params as $param) {
                if (!$param instanceof \aportela\DatabaseWrapper\Param\InterfaceParam) {
                    throw new \InvalidArgumentException("Invalid query parameter");
                }

                $value = $param->getValue();
                if ($value === null) {
                    $replacement = "NULL";
                } elseif ($param instanceof \aportela\DatabaseWrapper\Param\StringParam) {
                    $replacement = "'" . str_replace("'", "''", (string) $value) . "'";
                } elseif (is_bool($value)) {
                    $replacement = $value ? "TRUE" : "FALSE";
                } else {
                    $replacement = strval($value);
                }

                $replacements[$param->getName()] = $replacement;
            }

            // Replace longest placeholder names first so ":id" does not match the prefix of ":identifier"
            uksort($replacements, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
            $pattern = '/(?<![A-Za-z0-9_])(?:' . implode('|', array_map(static fn(string $name): string => preg_quote($name, '/'), array_keys($replacements))) . ')(?![A-Za-z0-9_])/';
            // Single pass with literal callback so placeholder-like text inside values is not replaced again
            $query = preg_replace_callback(
                $pattern,
                static fn(array $matches): string => $replacements[$matches[0]],
                $query
            ) ?? $query;
        }

        $query = preg_replace('/\s+/', ' ', $query) ?? $query;
        return (trim($query));
    }

    public function exec(string $query): int|false
    {
        $this->logger->debug("DatabaseWrapper::exec", ["SQL" => $this->parseQuery($query)]);
        $rowCount = 0;
        try {
            $rowCount = $this->interfaceAdapter->exec($query);
        } catch (\aportela\DatabaseWrapper\Exception\DBException $dBException) {
            $previousException = $dBException->getPrevious();
            $this->logger->error("DatabaseWrapper::exec FAILED", ["ERROR" => $previousException instanceof \Throwable ? $previousException->getMessage() : $dBException->getMessage()]);
            throw $dBException;
        }

        return ($rowCount);
    }

    /**
     * @param array<\aportela\DatabaseWrapper\Param\InterfaceParam> $params
     */
    public function execute(string $query, array $params = []): bool
    {
        $this->logger->debug("DatabaseWrapper::execute", ["SQL" => $this->parseQuery($query, $params)]);
        $success = false;
        try {
            $success = $this->interfaceAdapter->execute($query, $params);
        } catch (\aportela\DatabaseWrapper\Exception\DBException $dBException) {
            $previousException = $dBException->getPrevious();
            $this->logger->error("DatabaseWrapper::execute FAILED", ["ERROR" => $previousException instanceof \Throwable ? $previousException->getMessage() : $dBException->getMessage()]);
            throw $dBException;
        }

        return ($success);
    }

    /**
     * @param array<\aportela\DatabaseWrapper\Param\InterfaceParam> $params
     * @param (callable(array<Object>): mixed)|null $afterQueryFunction optional callback receiving rows; if it returns an array, that array replaces the result, otherwise in-place object mutations are kept
     * @return array<Object>
     */
    public function query(string $query, array $params = [], ?callable $afterQueryFunction = null): array
    {
        $this->logger->debug("DatabaseWrapper::query", ["SQL" => $this->parseQuery($query, $params)]);
        $rows = [];
        try {
            $rows = $this->interfaceAdapter->query($query, $params);
        } catch (\aportela\DatabaseWrapper\Exception\DBException $dBException) {
            $previousException = $dBException->getPrevious();
            $this->logger->error("DatabaseWrapper::query FAILED", ["ERROR" => $previousException instanceof \Throwable ? $previousException->getMessage() : $dBException->getMessage()]);
            throw $dBException;
        }

        if ($afterQueryFunction !== null) {
            $processedRows = $afterQueryFunction($rows);
            if (is_array($processedRows)) {
                $validatedRows = [];
                foreach ($processedRows as $processedRow) {
                    if (!is_object($processedRow)) {
                        throw new \UnexpectedValueException("afterQueryFunction must return an array of objects");
                    }

                    $validatedRows[] = $processedRow;
                }

                $rows = $validatedRows;
            }
        }

        return ($rows);
    }

    public function close(): void
    {
        $this->interfaceAdapter->close();
    }

    public function isSchemaInstalled(): bool
    {
        $this->logger->info("DatabaseWrapper::isSchemaInstalled");
        return ($this->interfaceAdapter->isSchemaInstalled());
    }

    public function installSchema(): bool
    {
        $this->logger->info("DatabaseWrapper::installSchema");
        if ($this->isSchemaInstalled()) {
            $this->logger->info("DatabaseWrapper::installSchema SKIPPED (already installed)");
            return (true);
        }

        // allow transactions only for sqlite/postgresql adapters
        // FROM php documentation:
        // Some databases, including MySQL, automatically issue an implicit COMMIT when a database definition language (DDL) statement such as DROP TABLE or CREATE TABLE is issued within a transaction.
        // The implicit COMMIT will prevent you from rolling back any other changes within the transaction boundary.
        $useTransaction = false;
        if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter || $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter) {
            $useTransaction = true;
        } elseif (!$this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOMariaDBAdapter) {
            throw new \aportela\DatabaseWrapper\Exception\DBException("DB::installSchema FAILED", \aportela\DatabaseWrapper\Exception\DBExceptionCode::INVALID_ADAPTER->value);
        }

        $success = $useTransaction ? $this->beginTransaction() : true;
        if (!$success) {
            $this->logger->emergency("DatabaseWrapper::installSchema FAILED (ERROR OPENING TRANSACTION)");
            return (false);
        }

        $installed = false;
        try {
            foreach ($this->interfaceAdapter->getSchema()->getInstallQueries() as $query) {
                $this->exec($query);
            }

            $installed = true;
        } catch (\aportela\DatabaseWrapper\Exception\DBException $e) {
            $previousException = $e->getPrevious();
            $this->logger->error("DatabaseWrapper::installSchema FAILED", ["ERROR" => $previousException instanceof \Throwable ? $previousException->getMessage() : $e->getMessage()]);
        } finally {
            if ($installed) {
                if ($useTransaction) {
                    $this->commit();
                }

                $this->logger->info("DatabaseWrapper::installSchema SUCCESS");
            } else {
                if ($useTransaction) {
                    $this->rollback();
                }

                $this->logger->emergency("DatabaseWrapper::installSchema FAILED");
            }
        }

        return ($installed);
    }

    public function getCurrentSchemaVersion(): int
    {
        $this->logger->info("DatabaseWrapper::getCurrentSchemaVersion");
        $results = $this->query($this->interfaceAdapter->getSchema()->getLastVersionQuery());
        if (count($results) === 1 && isset($results[0]->release_number) && is_numeric($results[0]->release_number)) {
            return (intval($results[0]->release_number));
        } else {
            return (-1);
        }
    }

    public function getUpgradeSchemaVersion(): int
    {
        $this->logger->info("DatabaseWrapper::getUpgradeSchemaVersion");
        $lastVersion = -1;
        foreach (array_keys($this->interfaceAdapter->getSchema()->getUpgradeQueries()) as $version) {
            if ($version > $lastVersion) {
                $lastVersion = $version;
            }
        }

        return ($lastVersion);
    }

    public function upgradeSchema(bool $backup = true): int
    {
        $this->logger->info("DatabaseWrapper::upgradeSchema");
        $results = $this->query($this->interfaceAdapter->getSchema()->getLastVersionQuery());
        if (count($results) !== 1) {
            $this->logger->emergency("DatabaseWrapper::upgradeSchema FAILED (NO PREVIOUS VERSION FOUND)");
            return (-1);
        }

        $releaseNumber = $results[0]->release_number ?? null;
        if (!is_numeric($releaseNumber)) {
            $this->logger->emergency("DatabaseWrapper::upgradeSchema FAILED (INVALID CURRENT VERSION)");
            return (-1);
        }

        $currentVersion = (int) $releaseNumber;
        $upgradeQueries = $this->interfaceAdapter->getSchema()->getUpgradeQueries();
        // apply upgrades in ascending version order even if the schema file is not sorted
        ksort($upgradeQueries, SORT_NUMERIC);
        $pendingVersions = [];
        foreach ($upgradeQueries as $version => $queries) {
            if ($version > $currentVersion) {
                $pendingVersions[$version] = $queries;
            }
        }

        if ($pendingVersions === []) {
            $this->logger->info("DatabaseWrapper::upgradeSchema SKIPPED (already at latest version " . $currentVersion . ")");
            return ($currentVersion);
        }

        if ($backup) {
            if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter) {
                $backupFile = $this->interfaceAdapter->backup("");
                $this->logger->info("DatabaseWrapper::upgradeSchema backup created", ["path" => $backupFile]);
            } else {
                $this->logger->info("DatabaseWrapper::upgradeSchema backup skipped (not supported by adapter)");
            }
        }

        // allow transactions only for sqlite/postgresql adapters
        // FROM php documentation:
        // Some databases, including MySQL, automatically issue an implicit COMMIT when a database definition language (DDL) statement such as DROP TABLE or CREATE TABLE is issued within a transaction.
        // The implicit COMMIT will prevent you from rolling back any other changes within the transaction boundary.
        $useTransaction = false;
        if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter || $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter) {
            $useTransaction = true;
        } elseif (!$this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOMariaDBAdapter) {
            throw new \aportela\DatabaseWrapper\Exception\DBException("DB::upgradeSchema FAILED", \aportela\DatabaseWrapper\Exception\DBExceptionCode::INVALID_ADAPTER->value);
        }

        $transactionStarted = $useTransaction ? $this->beginTransaction() : true;
        if (!$transactionStarted) {
            $this->logger->emergency("DatabaseWrapper::upgradeSchema FAILED (ERROR OPENING TRANSACTION)");
            return (-1);
        }

        $success = false;
        try {
            foreach ($pendingVersions as $version => $queries) {
                foreach ($queries as $query) {
                    if ($this->exec($query) === false) {
                        throw new \aportela\DatabaseWrapper\Exception\DBException("DB::upgradeSchema FAILED (query execution returned false)", \aportela\DatabaseWrapper\Exception\DBExceptionCode::EXEC->value);
                    }
                }

                $stored = $this->execute(
                    $this->interfaceAdapter->getSchema()->getSetVersionQuery(),
                    [
                        new \aportela\DatabaseWrapper\Param\IntegerParam(":release_number", $version),
                    ]
                );
                if (!$stored) {
                    throw new \aportela\DatabaseWrapper\Exception\DBException("DB::upgradeSchema FAILED (unable to store schema version " . $version . ")", \aportela\DatabaseWrapper\Exception\DBExceptionCode::EXECUTE->value);
                }

                $currentVersion = $version;
                $this->logger->info("DatabaseWrapper::upgradeSchema version upgraded to " . $currentVersion);
            }

            $success = true;
        } catch (\aportela\DatabaseWrapper\Exception\DBException $e) {
            $previousException = $e->getPrevious();
            $this->logger->error("DatabaseWrapper::upgradeSchema FAILED", ["ERROR" => $previousException instanceof \Throwable ? $previousException->getMessage() : $e->getMessage()]);
        } finally {
            if ($success) {
                if ($useTransaction) {
                    $this->commit();
                }

                $this->logger->info("DatabaseWrapper::upgradeSchema SUCCESS");
            } else {
                if ($useTransaction) {
                    $this->rollback();
                }

                $this->logger->emergency("DatabaseWrapper::upgradeSchema FAILED");
            }
        }

        return ($success ? $currentVersion : -1);
    }

    public function backup(string $path = ""): string
    {
        if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter) {
            return ($this->interfaceAdapter->backup($path));
        } else {
            throw new \aportela\DatabaseWrapper\Exception\DBException("DB::backup FAILED", \aportela\DatabaseWrapper\Exception\DBExceptionCode::INVALID_ADAPTER->value);
        }
    }

    public function getAdapterType(): \aportela\DatabaseWrapper\Adapter\AdapterType
    {
        switch ($this->interfaceAdapter::class) {
            case "aportela\DatabaseWrapper\Adapter\PDOMariaDBAdapter":
                return \aportela\DatabaseWrapper\Adapter\AdapterType::PDO_MariaDB;
            case "aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter":
                return \aportela\DatabaseWrapper\Adapter\AdapterType::PDO_PostgreSQL;
            case "aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter":
                return \aportela\DatabaseWrapper\Adapter\AdapterType::PDO_SQLite;
            default:
                return \aportela\DatabaseWrapper\Adapter\AdapterType::NONE;
        }
    }
}
