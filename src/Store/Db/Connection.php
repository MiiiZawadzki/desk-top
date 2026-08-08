<?php

declare(strict_types=1);

namespace App\Store\Db;

use PDO;
use PDOStatement;
use Throwable;

/** Wraps PDO with the SQL dialect, so repositories never touch PDO directly. */
final class Connection
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Dialect $dialect,
    ) {
    }

    /**
     * Driver comes from the DSN scheme, e.g. "sqlite:/path/db.sqlite"
     *
     * @param  string  $dsn
     * @param  string|null  $user
     * @param  string|null  $password
     * @return self
     */
    public static function fromDsn(string $dsn, ?string $user = null, ?string $password = null): self
    {
        $driver = strtok($dsn, ':') ?: '';

        $dialect = match ($driver) {
            'sqlite' => new SqliteDialect(),
            default => throw new \InvalidArgumentException("unsupported database driver: {$driver}"),
        };

        $pdo = new PDO($dsn, $user, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        if ($driver === 'sqlite') {
            // WAL: concurrent reads don't block on a writer.
            $pdo->exec('PRAGMA journal_mode = WAL');
        }

        return new self($pdo, $dialect);
    }

    /**
     * @return Dialect
     */
    public function dialect(): Dialect
    {
        return $this->dialect;
    }

    /**
     * Raw handle, for code that still needs PDO directly.
     *
     * @return PDO
     */
    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @param  string  $sql
     * @return PDOStatement
     */
    public function prepare(string $sql): PDOStatement
    {
        return $this->pdo->prepare($sql);
    }

    /**
     * @param  string  $sql
     * @return PDOStatement
     */
    public function query(string $sql): PDOStatement
    {
        return $this->pdo->query($sql);
    }

    /**
     * @param  string  $sql
     * @return int
     */
    public function exec(string $sql): int
    {
        return (int)$this->pdo->exec($sql);
    }

    /**
     * @return string
     */
    public function lastInsertId(): string
    {
        return (string)$this->pdo->lastInsertId();
    }

    /**
     * @return void
     */
    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    /**
     * @return void
     */
    public function commit(): void
    {
        $this->pdo->commit();
    }

    /**
     * @return void
     */
    public function rollBack(): void
    {
        $this->pdo->rollBack();
    }

    /**
     * Run $fn in a transaction; commit on success, roll back on any throwable.
     *
     * @template T
     * @param  callable(self): T  $fn
     * @return T
     * @throws Throwable
     */
    public function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $fn($this);
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
