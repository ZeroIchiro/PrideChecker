<?php
declare(strict_types=1);
/**
 * PrideChecker — Datenbankzugriff.
 *
 * Ein einziger PDO-Einstiegspunkt mit echten Prepared Statements
 * (Emulation deaktiviert), Ausnahmen statt stiller Fehler.
 */

namespace PC;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $cfg = PC_CONFIG['db'] ?? null;
        if (!is_array($cfg) || !isset($cfg['host'], $cfg['name'], $cfg['user'])) {
            throw new RuntimeException('Datenbank-Konfiguration unvollständig.');
        }

        $charset = $cfg['charset'] ?? 'utf8mb4';
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $cfg['host'], $cfg['name'], $charset);

        try {
            self::$pdo = new PDO($dsn, (string) $cfg['user'], (string) ($cfg['pass'] ?? ''), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
        } catch (PDOException $e) {
            error_log('[PrideChecker] DB-Verbindung fehlgeschlagen: ' . $e->getMessage());
            throw new RuntimeException('Datenbank nicht erreichbar.', 0, $e);
        }

        return self::$pdo;
    }

    /** Führt ein Prepared Statement aus und gibt das Statement zurück. */
    public static function run(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** Alle Zeilen als assoziative Arrays. */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** Genau eine Zeile oder null. */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** Skalaren Wert abfragen (erste Spalte der ersten Zeile). */
    public static function value(string $sql, array $params = []): mixed
    {
        $row = self::run($sql, $params)->fetch(PDO::FETCH_NUM);
        return $row === false ? null : $row[0];
    }

    /** INSERT und letzte ID. */
    public static function insert(string $sql, array $params = []): int
    {
        self::run($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    /** Transaktion ausführen; Rollback bei Ausnahme. Verschachtelte Aufrufe treten der äußeren Transaktion bei. */
    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $owns = !self::$txDepth;
        if ($owns) {
            $pdo->beginTransaction();
        }
        self::$txDepth++;

        try {
            $result = $fn();
            self::$txDepth--;
            if ($owns) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            self::$txDepth--;
            if ($owns && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static int $txDepth = 0;
}
