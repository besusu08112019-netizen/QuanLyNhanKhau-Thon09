<?php

namespace App\Models;

use App\Core\BaseModel;
use App\Core\RuntimePaths;
use PDO;

final class Backup extends BaseModel
{
    private const BACKUP_HEADER = '-- Quan Ly Hanh Chinh backup';
    private const AUTH_TABLES = ['users', 'user_sessions'];

    public function createSqlDump(int $userId): array
    {
        $tables = $this->fetchAll("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        $shared = $this->hasOtherTenantRows();
        $body = "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach ($tables as $row) {
            $table = array_values($row)[0];
            if (in_array(strtolower((string) $table), self::AUTH_TABLES, true)) continue;
            $scoped = $this->tenantColumnExists((string) $table);
            if ($shared && !$scoped) continue;
            $safeTable = str_replace('`', '``', $table);
            $create = $this->fetchOne('SHOW CREATE TABLE `' . $safeTable . '`');
            $body .= "DROP TABLE IF EXISTS `$safeTable`;\n" . ($create['Create Table'] ?? array_values($create)[1]) . ";\n\n";
            $records = $scoped
                ? $this->fetchAll('SELECT * FROM `' . $safeTable . '` WHERE village_id = :village_id', $this->withTenant())
                : $this->fetchAll('SELECT * FROM `' . $safeTable . '`');
            foreach ($records as $record) {
                $columns = array_map(fn($col) => '`' . str_replace('`', '``', $col) . '`', array_keys($record));
                $values = array_map(fn($value) => $value === null ? 'NULL' : $this->db->quote((string) $value, PDO::PARAM_STR), array_values($record));
                $body .= 'INSERT INTO `' . $safeTable . '` (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ");\n";
            }
            $body .= "\n";
        }
        $body .= "SET FOREIGN_KEY_CHECKS=1;\n";
        $sql = self::BACKUP_HEADER . "\n-- Created at: " . date('c') . "\n-- Signature: " . $this->backupSignature($body) . "\n" . $body;
        $fileName = 'Backup_' . date('Ymd_Hi') . '.sql';
        $checksum = hash('sha256', $sql);
        $backupPath = $this->backupRoot() . '/' . $fileName;
        if (@file_put_contents($backupPath, $sql, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write tenant backup file');
        }
        $columns = ['file_name', 'file_path', 'file_size', 'checksum', 'status', 'created_by'];
        $params = ['file_name' => $fileName, 'file_path' => 'backups/' . $fileName, 'file_size' => strlen($sql), 'checksum' => $checksum, 'status' => 'SUCCESS', 'created_by' => $userId];
        $this->addTenantInsert('backups', $columns, $params);
        $this->insert('INSERT INTO backups (' . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')', $params);
        return ['fileName' => $fileName, 'content' => $sql, 'size' => strlen($sql), 'checksum' => $checksum];
    }

    public function restoreSql(string $sql, int $userId): array
    {
        $sql = trim($sql);
        if ($sql === '') throw new \RuntimeException('Restore SQL content is empty');
        $this->validateRestoreSql($sql);
        $tables = $this->restoreTables($sql);
        $foreignKeys = (int) $this->db->query('SELECT @@SESSION.foreign_key_checks')->fetchColumn();
        $this->db->exec('SET SESSION foreign_key_checks=0');
        try {
            $this->db->beginTransaction();
            $count = 0;
            foreach ($tables as $table => $inserts) {
                if (in_array(strtolower($table), self::AUTH_TABLES, true) || strtolower($table) === 'audit_logs') continue;
                if ($this->tenantColumnExists($table)) {
                    $this->execute("DELETE FROM `$table` WHERE village_id = :village_id", $this->withTenant());
                } else {
                    $this->db->exec("DELETE FROM `$table`");
                }
                foreach ($inserts as $insert) {
                    $this->db->exec($insert);
                    $count++;
                }
            }
            $checksum = hash('sha256', $sql);
            $columns = ['file_name', 'file_path', 'file_size', 'checksum', 'status', 'created_by', 'restored_at', 'restored_by'];
            $params = ['file_name' => 'Restore_' . date('Ymd_Hi') . '.sql', 'file_path' => 'restore://inline', 'file_size' => strlen($sql), 'checksum' => $checksum, 'status' => 'RESTORED', 'created_by' => $userId, 'restored_at' => date('Y-m-d H:i:s'), 'restored_by' => $userId];
            $this->addTenantInsert('backups', $columns, $params);
            $this->insert('INSERT INTO backups (' . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')', $params);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        } finally {
            $this->db->exec('SET SESSION foreign_key_checks=' . $foreignKeys);
        }
        return ['statements' => $count, 'checksum' => $checksum];
    }

    private function restoreTables(string $sql): array
    {
        $body = preg_replace('/\A--[^\r\n]*(?:\r?\n--[^\r\n]*)*\r?\n/', '', $sql);
        $statements = $this->splitBackupStatements($body ?? '');
        $tables = [];
        $definitions = [];
        $tenantColumns = [];
        $shared = $this->hasOtherTenantRows();
        $tenant = (string) $this->tenantId();
        $literal = <<<'REGEX'
'(?:[^'\\]++|\\.|'')*+'|NULL
REGEX;
        foreach ($statements as $statement) {
            if (in_array($statement, ['SET NAMES utf8mb4', 'SET FOREIGN_KEY_CHECKS=0', 'SET FOREIGN_KEY_CHECKS=1'], true)) continue;
            if (preg_match('/\ADROP TABLE IF EXISTS `([a-zA-Z0-9_]+)`\z/', $statement, $match)) {
                $table = $match[1];
                $metadata = $this->fetchOne('SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:name', ['name' => $table]);
                if (isset($tables[$table]) || strcasecmp((string) ($metadata['ENGINE'] ?? ''), 'InnoDB') !== 0) {
                    throw new \RuntimeException('Restore requires matching transactional tables');
                }
                $tenantColumns[$table] = $this->tenantColumnExists($table);
                $tables[$table] = [];
                continue;
            }
            if (preg_match('/\ACREATE TABLE `([a-zA-Z0-9_]+)`\s/i', $statement, $match) && isset($tables[$match[1]]) && !isset($definitions[$match[1]])) {
                $definitions[$match[1]] = true;
                continue;
            }
            if (!preg_match('/\AINSERT INTO `([a-zA-Z0-9_]+)` \((`[a-zA-Z0-9_]+`(?:,`[a-zA-Z0-9_]+`)*)\) VALUES \((.*)\)\z/s', $statement, $match) ||
                !isset($definitions[$match[1]]) || preg_match("~\A(?:$literal)(?:,(?:$literal))*+\z~s", $match[3]) !== 1) {
                throw new \RuntimeException('Unsupported backup statement');
            }
            if ($tenantColumns[$match[1]]) {
                $index = array_search('`village_id`', explode(',', $match[2]), true);
                $values = str_getcsv($match[3], ',', "'", "\\");
                if ($index === false || ($values[$index] ?? null) !== $tenant) {
                    throw new \RuntimeException('Backup rows do not belong to this tenant');
                }
            }
            $tables[$match[1]][] = $statement;
        }
        if (!$tables || count($tables) !== count($definitions) || !isset($tables['backups'])) {
            throw new \RuntimeException('Incomplete application backup');
        }
        return $shared ? array_intersect_key($tables, array_filter($tenantColumns)) : $tables;
    }

    private function hasOtherTenantRows(): bool
    {
        $tables = $this->fetchAll(
            "SELECT c.TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS c
             INNER JOIN INFORMATION_SCHEMA.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
             WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLUMN_NAME = 'village_id' AND t.TABLE_TYPE = 'BASE TABLE'"
        );
        foreach ($tables as $row) {
            $table = str_replace('`', '``', (string) $row['TABLE_NAME']);
            if ($this->fetchOne("SELECT 1 AS found FROM `$table` WHERE village_id <> :village_id LIMIT 1", $this->withTenant())) return true;
        }
        return false;
    }

    private function splitBackupStatements(string $sql): array
    {
        $statements = [];
        $start = 0;
        $quote = '';
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $character = $sql[$i];
            if ($quote !== '') {
                if ($character === '\\' && $quote !== '`') {
                    $i++;
                } elseif ($character === $quote) {
                    if (($sql[$i + 1] ?? '') === $quote) $i++;
                    else $quote = '';
                }
                continue;
            }
            if (in_array($character, ["'", '"', '`'], true)) $quote = $character;
            elseif ($character === ';') {
                $statement = trim(substr($sql, $start, $i - $start));
                if ($statement !== '') $statements[] = $statement;
                $start = $i + 1;
            }
        }
        if ($quote !== '' || trim(substr($sql, $start)) !== '') throw new \RuntimeException('Incomplete backup statement');
        return $statements;
    }

    private function validateRestoreSql(string $sql): void
    {
        if (!str_contains($sql, self::BACKUP_HEADER)) {
            throw new \RuntimeException('Restore SQL must be generated by this application');
        }
        if (!$this->verifyBackupSignature($sql)) {
            throw new \RuntimeException('Restore SQL signature is invalid');
        }

    }

    private function backupSignature(string $body): string
    {
        $config = require BASE_PATH . '/config/app.php';
        return hash_hmac('sha256', rtrim($body), (string) ($config['app_key'] ?? ''));
    }

    private function verifyBackupSignature(string $sql): bool
    {
        if (!preg_match('/^-- Signature:\s*([a-f0-9]{64})$/mi', $sql, $matches)) {
            return false;
        }
        $body = preg_replace('/^-- Quan Ly Hanh Chinh backup\r?\n-- Created at:.*\r?\n-- Signature:\s*[a-f0-9]{64}\r?\n/mi', '', $sql, 1);
        return is_string($body) && hash_equals(strtolower($matches[1]), $this->backupSignature($body));
    }

    private function backupRoot(): string
    {
        $config = is_file(BASE_PATH . '/config/app.php') ? require BASE_PATH . '/config/app.php' : [];
        return RuntimePaths::backupRoot((string) ($config['backup_path'] ?? ''));
    }

    public function paginate(array $filters = []): array
    {
        [$page, $pageSize, $offset] = $this->page((int) ($filters['page'] ?? 1), (int) ($filters['pageSize'] ?? 20));
        $where = $this->tenantWhere('b', 'backups');
        $params = $this->withTenant();
        $total = (int) $this->fetchOne("SELECT COUNT(*) AS total FROM backups b WHERE $where", $params)['total'];
        $items = $this->fetchAll("SELECT b.*, u.email AS created_by_email FROM backups b LEFT JOIN users u ON u.id=b.created_by WHERE $where ORDER BY b.created_at DESC LIMIT $pageSize OFFSET $offset", $params);
        return $this->paginated($items, $page, $pageSize, $total);
    }
}
