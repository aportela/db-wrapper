<?php

declare(strict_types=1);

namespace aportela\DatabaseWrapper\Adapter;

final class PDOPostgreSQLAdapter extends PDOBaseAdapter
{
    public const int DEFAULT_PORT = 5432;

    public ?string $dbName;

    /**
     * @param array<int, mixed> $options
     */
    public function __construct(string $host, int $port, string $dbName, string $username, string $password, array $options = [], string $upgradeSchemaPath = "")
    {
        try {
            $this->dbName = $dbName;
            $this->dbh = new \PDO(
                sprintf("pgsql:host=%s;port=%d;dbname=%s;user=%s;password=%s", $host, $port, $dbName, $username, $password),
                null,
                null,
                self::withExceptionMode($options)
            );
            $this->schema = new \aportela\DatabaseWrapper\Schema\PDOPostgreSQLSchema(
                $upgradeSchemaPath,
                \aportela\DatabaseWrapper\Schema\PDOPostgreSQLSchema::INSTALL_QUERIES,
                \aportela\DatabaseWrapper\Schema\PDOPostgreSQLSchema::SET_CURRENT_VERSION_QUERY,
                \aportela\DatabaseWrapper\Schema\PDOPostgreSQLSchema::GET_CURRENT_VERSION_QUERY
            );
        } catch (\PDOException $pdoException) {
            throw new \aportela\DatabaseWrapper\Exception\DBException("PDOPostgreSQLAdapter::__construct FAILED", \aportela\DatabaseWrapper\Exception\DBExceptionCode::CONSTRUCTOR->value, $pdoException);
        }
    }

    #[\Override]
    public function isSchemaInstalled(): bool
    {
        $results = $this->query(" SELECT COUNT(*) AS table_count FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'VERSION'; ");
        if (!(count($results) === 1 && isset($results[0]->table_count) && $results[0]->table_count == 1)) {
            return (false);
        }

        $versionResults = $this->query(' SELECT COUNT(*) AS version_count FROM "VERSION"; ');
        $versionCount = $versionResults[0]->version_count ?? null;
        return (count($versionResults) === 1 && is_numeric($versionCount) && (int) $versionCount > 0);
    }
}
