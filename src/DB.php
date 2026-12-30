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
     * @return array<Object>
     */
    public function query(string $query, array $params = [], ?callable $afterQueryFunction = null): array
    {
        $this->logger->debug("DatabaseWrapper::query", ["SQL" => $this->parseQuery($query, $params)]);
        $rows = [];
        try {
            $rows = $this->interfaceAdapter->query($query, $params);
            if ($afterQueryFunction != null) {
                call_user_func($afterQueryFunction, $rows);
            }
        } catch (\aportela\DatabaseWrapper\Exception\DBException $dBException) {
            $previousException = $dBException->getPrevious();
            $this->logger->error("DatabaseWrapper::query FAILED", ["ERROR" => $previousException instanceof \Throwable ? $previousException->getMessage() : $dBException->getMessage()]);
            throw $dBException;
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
        // allow transactions only for sqlite adapters
        // FROM php documentation:
        // Some databases, including MySQL, automatically issue an implicit COMMIT when a database definition language (DDL) statement such as DROP TABLE or CREATE TABLE is issued within a transaction.
        // The implicit COMMIT will prevent you from rolling back any other changes within the transaction boundary.
        $success = false;
        if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter || $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter) {
            $success = $this->beginTransaction();
        } elseif ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOMariaDBAdapter) {
            $success = true;
        } else {
            throw new \aportela\DatabaseWrapper\Exception\DBException("DB::isSchemaInstalled FAILED", \aportela\DatabaseWrapper\Exception\DBExceptionCode::INVALID_ADAPTER->value);
        }

        if ($success) {
            $installed = false;
            try {
                foreach ($this->interfaceAdapter->getSchema()->getInstallQueries() as $query) {
                    $this->exec($query);
                }

                $installed = true;
            } catch (\aportela\DatabaseWrapper\Exception\DBException $e) {
                $this->logger->error("DatabaseWrapper::installSchema", [$e->getMessage()]);
            } finally {
                if ($installed) {
                    if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter || $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter) {
                        $this->commit();
                    }

                    $this->logger->info("DatabaseWrapper::installSchema SUCCESS");
                } else {
                    if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter || $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter) {
                        $this->rollback();
                    }

                    $this->logger->emergency("DatabaseWrapper::installSchema FAILED");
                }
            }

            return ($installed);
        } else {
            $this->logger->emergency("DatabaseWrapper::installSchema FAILED (ERROR OPENING TRANSACTION)");
            return (false);
        }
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
        if (count($results) === 1) {
            if ($backup && $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter) {
                $this->interfaceAdapter->backup("");
            }

            // allow transactions only for sqlite adapters
            // FROM php documentation:
            // Some databases, including MySQL, automatically issue an implicit COMMIT when a database definition language (DDL) statement such as DROP TABLE or CREATE TABLE is issued within a transaction.
            // The implicit COMMIT will prevent you from rolling back any other changes within the transaction boundary.
            $success = false;
            if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter || $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter) {
                $success = $this->beginTransaction();
            } elseif ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOMariaDBAdapter) {
                $success = true;
            } else {
                throw new \aportela\DatabaseWrapper\Exception\DBException("DB::isSchemaInstalled FAILED", \aportela\DatabaseWrapper\Exception\DBExceptionCode::INVALID_ADAPTER->value);
            }

            if ($success && isset($results[0]->release_number)) {
                $success = false;
                $currentVersion = $results[0]->release_number;
                try {
                    foreach ($this->interfaceAdapter->getSchema()->getUpgradeQueries() as $version => $queries) {
                        if ($version > $currentVersion) {
                            foreach ($queries as $query) {
                                $this->exec($query);
                            }

                            $this->execute(
                                $this->interfaceAdapter->getSchema()->getSetVersionQuery(),
                                [
                                    new \aportela\DatabaseWrapper\Param\IntegerParam(":release_number", $version),
                                ]
                            );
                            $currentVersion = $version;
                            $this->logger->info("DatabaseWrapper::upgradeSchema version upgraded to " . $currentVersion);
                        }
                    }

                    $success = true;
                } catch (\aportela\DatabaseWrapper\Exception\DBException $e) {
                    throw $e;
                } finally {
                    if ($success) {
                        if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter || $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter) {
                            $this->commit();
                        }

                        $this->logger->info("DatabaseWrapper::upgradeSchema SUCCESS");
                    } else {
                        if ($this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter || $this->interfaceAdapter instanceof \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter) {
                            $this->rollback();
                        }

                        $this->logger->emergency("DatabaseWrapper::upgradeSchema FAILED");
                    }
                }

                if (is_numeric($currentVersion)) {
                    return (intval($currentVersion));
                } else {
                    $this->logger->emergency("DatabaseWrapper::upgradeSchema FAILED (INVALID CURRENT VERSION)");
                    return (-1);
                }
            } else {
                $this->logger->emergency("DatabaseWrapper::upgradeSchema FAILED (ERROR OPENING TRANSACTION)");
                return (-1);
            }
        } else {
            $this->logger->emergency("DatabaseWrapper::upgradeSchema FAILED (NO PREVIOUS VERSION FOUND)");
            return (-1);
        }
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
