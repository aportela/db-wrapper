# db-wrapper

Custom PHP PDO database wrapper

## Requirements

- Minimum PHP version: 8.4

## Limitations

Only SQLite, MariaDB/MySQL and PostgreSQL adapters are supported at this time.

# Install

```shell
composer require "aportela/db-wrapper"
```

# Install / initialize (SQLite) database example

```php
<?php
    require __DIR__ . DIRECTORY_SEPARATOR . "vendor" . DIRECTORY_SEPARATOR . "autoload.php";

    $settings = array
    (
        "database" => array
        (
            // SQLite settings (filename & path)
            "filename" => "test.db",
            "path" => __DIR__ . DIRECTORY_SEPARATOR . "data" . DIRECTORY_SEPARATOR,
            // custom extra settings for other adapters (MariaDB/PostgreSQL)
            /*
            "host" => "127.0.0.1",
            "port" => 3306,
            "username" => "foo",
            "password" => "bar",
            "db" => "mydb"
            */
        ),
        /* uncomment the next setting and comment out the NullLogger line if you want file logs with the custom rotating handler (requires monolog/monolog) */
        /*
        "logger" => array
        (
            "name" => "test",
            "filename" => "test-DEBUG.log",
            "path" => __DIR__ . DIRECTORY_SEPARATOR . "data" . DIRECTORY_SEPARATOR . "logs" . DIRECTORY_SEPARATOR,
            "level" => \Monolog\Logger::DEBUG
        )
        */
    );

    // create database directory if not found
    if (! file_exists($settings["database"]["path"]))
    {
        mkdir($settings["database"]["path"]);
    }

    /*
    // uncomment this and comment out the NullLogger line if you want file logs with the custom rotating handler (requires monolog/monolog)
    // create log directory if not found
    if (! file_exists($settings["logger"]["path"]))
    {
        mkdir($settings["logger"]["path"]);
    }

    // logger (Monolog) definition
    $logger = new \Monolog\Logger($settings["logger"]["name"]);
    $logger->pushProcessor(new \Monolog\Processor\UidProcessor());
    $handler = new \Monolog\Handler\RotatingFileHandler($settings["logger"]["path"] . $settings["logger"]["filename"], 0, $settings["logger"]["level"]);
    $handler->setFilenameFormat('{date}/{filename}', \Monolog\Handler\RotatingFileHandler::FILE_PER_DAY);
    $logger->pushHandler($handler);
    */

    // null logger (PSR-3) definition
    $logger = new \Psr\Log\NullLogger();

    // we are using PDO sqlite adapter
    $adapter = new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(
        $settings["database"]["path"] . $settings["database"]["filename"],
        // PDO options
        [
            // turn off persistent connections
            \PDO::ATTR_PERSISTENT => false,
            // enable exceptions
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            // emulate prepared statements
            \PDO::ATTR_EMULATE_PREPARES => true,
            // set default fetch mode to associative arrays
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ],
        // optional flags, bitmask to set "PRAGMA journal_mode = WAL" && "PRAGMA foreign_keys = ON"
        \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter::FLAGS_PRAGMA_JOURNAL_WAL | \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter::FLAGS_PRAGMA_FOREIGN_KEYS_ON
    );
    /*
    // MariaDB adapter
    $adapter = new \aportela\DatabaseWrapper\Adapter\PDOMariaDBAdapter(
        $settings["database"]["host"],
        $settings["database"]["port"],
        $settings["database"]["db"],
        $settings["database"]["username"],
        $settings["database"]["password"],
        // PDO options
        [
            // turn off persistent connections
            \PDO::ATTR_PERSISTENT => false,
            // enable exceptions
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            // emulate prepared statements
            \PDO::ATTR_EMULATE_PREPARES => true,
            // set default fetch mode to associative arrays
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]
    );
    // PostgreSQL adapter
    $adapter = new \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter(
        $settings["database"]["host"],
        $settings["database"]["port"],
        $settings["database"]["db"],
        $settings["database"]["username"],
        $settings["database"]["password"],
        // PDO options
        [
            // turn off persistent connections
            \PDO::ATTR_PERSISTENT => false,
            // enable exceptions
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            // emulate prepared statements
            \PDO::ATTR_EMULATE_PREPARES => true,
            // set default fetch mode to associative arrays
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]
    );
    */
    // main object
    $db = new \aportela\DatabaseWrapper\DB(
        $adapter,
        $logger
    );

    $success = true;
    // check if the database is already installed (install schema with version table already exists)
    if (! $db->isSchemaInstalled())
    {
        if ($db->installSchema())
        {
            echo "Database install success" . PHP_EOL;
        } else
        {
            echo "Database install error, check logs" . PHP_EOL;
            $success = false;
        }
    } else
    {
        echo "Database already installed" . PHP_EOL;
    }

    if ($success)
    {
        $results = $db->query(" SELECT release_number, release_date FROM VERSION ORDER BY release_number DESC LIMIT 1; ");
        if (is_array($results) && count($results) == 1)
        {
            echo sprintf("Current version: %s (installed on: %s)%s", $results[0]->release_number, $results[0]->release_date, PHP_EOL);
        }
        else
        {
            echo "SQL error" . PHP_EOL;
        }
    }
?>
```

# Upgrade (SQLite) schema & execute some queries

```php
<?php
    require __DIR__ . DIRECTORY_SEPARATOR . "vendor" . DIRECTORY_SEPARATOR . "autoload.php";

    $settings = array(
        "database" => array(
            // SQLite settings (filename & path)
            "filename" => "test.db",
            "path" => __DIR__ . DIRECTORY_SEPARATOR . "data" . DIRECTORY_SEPARATOR,
            "upgradeSchemaPath" => __DIR__ . DIRECTORY_SEPARATOR . "upgrade.php",
            // custom extra settings for other adapters (MariaDB/PostgreSQL)
            /*
                "host" => "127.0.0.1",
                "port" => 3306,
                "username" => "foo",
                "password" => "bar",
                "db" => "mydb"
                */
        ),
        /* uncomment the next setting and comment out the NullLogger line if you want file logs with the custom rotating handler (requires monolog/monolog) */
        /*
            "logger" => array
            (
                "name" => "test",
                "filename" => "test-DEBUG.log",
                "path" => __DIR__ . DIRECTORY_SEPARATOR . "data" . DIRECTORY_SEPARATOR . "logs" . DIRECTORY_SEPARATOR,
                "level" => \Monolog\Logger::DEBUG
            )
            */
    );

    // create database directory if not found
    if (! file_exists($settings["database"]["path"])) {
        mkdir($settings["database"]["path"]);
    }

    if (! file_exists($settings["database"]["upgradeSchemaPath"])) {
        die(sprintf("Upgrade schema not found (at %s)%s", $settings["database"]["upgradeSchemaPath"], PHP_EOL));
    }

    /*
        // uncomment this and comment out the NullLogger line if you want file logs with the custom rotating handler (requires monolog/monolog)
        // create log directory if not found
        if (! file_exists($settings["logger"]["path"]))
        {
            mkdir($settings["logger"]["path"]);
        }

        // logger (Monolog) definition
        $logger = new \Monolog\Logger($settings["logger"]["name"]);
        $logger->pushProcessor(new \Monolog\Processor\UidProcessor());
        $handler = new \Monolog\Handler\RotatingFileHandler($settings["logger"]["path"] . $settings["logger"]["filename"], 0, $settings["logger"]["level"]);
        $handler->setFilenameFormat('{date}/{filename}', \Monolog\Handler\RotatingFileHandler::FILE_PER_DAY);
        $logger->pushHandler($handler);
        */

    // null logger (PSR-3) definition
    $logger = new \Psr\Log\NullLogger();

    // we are using the PDO SQLite adapter; also set the upgrade schema file (point to a local file)
    $adapter = new \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter(
        $settings["database"]["path"] . $settings["database"]["filename"],
        // PDO options
        [
            // turn off persistent connections
            \PDO::ATTR_PERSISTENT => false,
            // enable exceptions
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            // emulate prepared statements
            \PDO::ATTR_EMULATE_PREPARES => true,
            // set default fetch mode to associative arrays
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ],
        // optional flags, bitmask to set "PRAGMA journal_mode = WAL" && "PRAGMA foreign_keys = ON"
        \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter::FLAGS_PRAGMA_JOURNAL_WAL | \aportela\DatabaseWrapper\Adapter\PDOSQLiteAdapter::FLAGS_PRAGMA_FOREIGN_KEYS_ON,
        // see upgrade schema file definition in the next block of this README.md
        $settings["database"]["upgradeSchemaPath"]
    );

    /*
        // MariaDB adapter
        $adapter = new \aportela\DatabaseWrapper\Adapter\PDOMariaDBAdapter(
            $settings["database"]["host"],
            $settings["database"]["port"],
            $settings["database"]["db"],
            $settings["database"]["username"],
            $settings["database"]["password"],
            // PDO options
            [
                // turn off persistent connections
                \PDO::ATTR_PERSISTENT => false,
                // enable exceptions
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                // emulate prepared statements
                \PDO::ATTR_EMULATE_PREPARES => true,
                // set default fetch mode to associative arrays
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ],
            $settings["database"]["upgradeSchemaPath"]
        );
        // PostgreSQL adapter
        $adapter = new \aportela\DatabaseWrapper\Adapter\PDOPostgreSQLAdapter(
            $settings["database"]["host"],
            $settings["database"]["port"],
            $settings["database"]["db"],
            $settings["database"]["username"],
            $settings["database"]["password"],
            // PDO options
            [
                // turn off persistent connections
                \PDO::ATTR_PERSISTENT => false,
                // enable exceptions
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                // emulate prepared statements
                \PDO::ATTR_EMULATE_PREPARES => true,
                // set default fetch mode to associative arrays
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ],
            $settings["database"]["upgradeSchemaPath"]
        );
        */

    // main object
    $db = new \aportela\DatabaseWrapper\DB(
        $adapter,
        $logger
    );

    // try to upgrade the SQL schema to the latest version (SQLite creates a backup before modifying if there are pending upgrades; pass false to skip the backup, NOT RECOMMENDED)
    $currentVersion = $db->upgradeSchema(true);
    if ($currentVersion !== -1) {
        echo sprintf("Database upgrade success, current version: %s%s", $currentVersion, PHP_EOL);
        $db->exec(" CREATE TABLE IF NOT EXISTS MYTABLE (id INTEGER PRIMARY KEY, name VARCHAR(32)); ");
        $db->execute(
            " INSERT INTO MYTABLE (id, name) VALUES (:id, :name) ON CONFLICT DO UPDATE SET name = :name; ",
            [
                new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 1),
                new \aportela\DatabaseWrapper\Param\StringParam(":name", "foobar-" . uniqid())
            ]
        );

        $results = $db->query(" SELECT id, name FROM MYTABLE ORDER BY id DESC LIMIT 1 ");
        if (is_array($results) && count($results) == 1) {
            echo sprintf("Last row was id: %s - name: %s%s", $results[0]->id, $results[0]->name, PHP_EOL);
        } else {
            echo "SQL error, check logs" . PHP_EOL;
        }

        // after query custom function example for "parsing" rows
        // returning an array replaces the result (allows filtering/transforming rows);
        // if nothing is returned, in-place object mutations are kept
        $afterQueryFunction = function (array $rows): array {
            return array_map(
                function ($item) {
                    // duplicate name property into new customField
                    $item->customField = $item->name;
                    return ($item);
                },
                $rows
            );
        };
        // use custom params and (optional) after query callback
        $results = $db->query(
            " SELECT id, name FROM MYTABLE WHERE id > :id ORDER BY id DESC LIMIT 1 ",
            [
                new \aportela\DatabaseWrapper\Param\IntegerParam(":id", 0),
            ],
            $afterQueryFunction
        );
        if (is_array($results) && count($results) == 1) {
            echo sprintf("Last row was id: %s - name: %s - customField: %s%s", $results[0]->id, $results[0]->name, $results[0]->customField, PHP_EOL);
        } else {
            echo "SQL error, check logs" . PHP_EOL;
        }
    } else {
        echo "Database upgrade error, check logs" . PHP_EOL;
    }
```

# Upgrade schema file definition example

The path setting in the `$settings` block of the previous example is:

```php
$settings["database"]["upgradeSchemaPath"] = __DIR__ . DIRECTORY_SEPARATOR . "upgrade.php";
```

Note that the file must be a PHP file returning an `array<int, array<string>>` of SQL queries per version:

```php
<?php

    return
    (
        array
        (
            1 => array
            (
                " CREATE TABLE IF NOT EXISTS TABLEV1 (id INTEGER PRIMARY KEY); ",
                " INSERT INTO TABLEV1 VALUES (1); "
            ),
            2 => array
            (
                " CREATE TABLE IF NOT EXISTS TABLEV2 (id INTEGER PRIMARY KEY); ",
            )
        )
    );

?>
```

![PHP Composer](https://github.com/aportela/db-wrapper/actions/workflows/php.yml/badge.svg)
