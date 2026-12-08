<?php

declare(strict_types=1);

namespace Reskyu\GdriveBackup;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

class DatabaseDumper
{
    public function dumpToGzip(string $connectionName, string $outputPath): void
    {
        $directory = dirname($outputPath);
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create temporary backup directory: {$directory}");
        }

        $pdo = DB::connection($connectionName)->getPdo();
        $handle = gzopen($outputPath, 'wb9');

        if ($handle === false) {
            throw new RuntimeException("Unable to open gzip stream at: {$outputPath}");
        }

        try {
            $database = (string) DB::connection($connectionName)->getDatabaseName();

            gzwrite($handle, "-- Laravel GDrive DB Backup\n");
            gzwrite($handle, "-- Database: `{$database}`\n");
            gzwrite($handle, '-- Generated at: ' . now()->toDateTimeString() . "\n\n");
            gzwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n");
            gzwrite($handle, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $tables = $this->getTables($pdo);

            foreach ($tables as $table) {
                $this->dumpTable($pdo, $handle, $table);
            }

            gzwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            gzclose($handle);
        }
    }

    /**
     * @return array<int, string>
     */
    private function getTables(PDO $pdo): array
    {
        $statement = $pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'');
        if ($statement === false) {
            return [];
        }

        $tables = [];
        while ($row = $statement->fetch(PDO::FETCH_NUM)) {
            if (isset($row[0])) {
                $tables[] = (string) $row[0];
            }
        }

        return $tables;
    }

    /**
     * @param resource $handle
     */
    private function dumpTable(PDO $pdo, $handle, string $table): void
    {
        $escapedTable = str_replace('`', '``', $table);

        gzwrite($handle, "-- --------------------------------------------------------\n");
        gzwrite($handle, "-- Structure for table `{$escapedTable}`\n");
        gzwrite($handle, "-- --------------------------------------------------------\n\n");
        gzwrite($handle, "DROP TABLE IF EXISTS `{$escapedTable}`;\n");

        $createStmt = $pdo->query("SHOW CREATE TABLE `{$escapedTable}`");
        $createRow = $createStmt !== false ? $createStmt->fetch(PDO::FETCH_NUM) : false;

        if (is_array($createRow) && isset($createRow[1])) {
            gzwrite($handle, $createRow[1] . ";\n\n");
        }

        $dataStmt = $pdo->query("SELECT * FROM `{$escapedTable}`");
        if ($dataStmt === false) {
            return;
        }

        $batch = [];
        $columnList = null;

        while ($row = $dataStmt->fetch(PDO::FETCH_ASSOC)) {
            if ($columnList === null) {
                $columns = array_map(
                    fn (string $col): string => '`' . str_replace('`', '``', $col) . '`',
                    array_keys($row)
                );
                $columnList = implode(', ', $columns);
            }

            $values = array_map(fn (mixed $value): string => $this->formatSqlValue($pdo, $value), array_values($row));
            $batch[] = '(' . implode(', ', $values) . ')';

            if (count($batch) >= 250) {
                gzwrite($handle, "INSERT INTO `{$escapedTable}` ({$columnList}) VALUES\n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }

        if ($batch !== [] && $columnList !== null) {
            gzwrite($handle, "INSERT INTO `{$escapedTable}` ({$columnList}) VALUES\n" . implode(",\n", $batch) . ";\n");
        }

        gzwrite($handle, "\n");
    }

    private function formatSqlValue(PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $pdo->quote((string) $value);
    }
}