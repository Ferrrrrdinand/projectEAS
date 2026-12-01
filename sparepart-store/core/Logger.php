<?php
/**
 * Audit Log & Error File Logger
 */

declare(strict_types=1);

class Logger
{
    public static function audit(
        ?int $userId,
        string $action,
        ?string $tableName = null,
        ?int $recordId = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

            Database::insert(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    $action,
                    $tableName,
                    $recordId,
                    $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                    $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                    $ip,
                    $ua,
                ]
            );
        } catch (Throwable $e) {
            self::error('Gagal menulis audit_logs: ' . $e->getMessage());
        }
    }

    public static function error(string $message, array $context = []): void
    {
        if (!is_dir(LOG_PATH)) {
            @mkdir(LOG_PATH, 0755, true);
        }
        $line = sprintf(
            "[%s] ERROR: %s %s\n",
            date('Y-m-d H:i:s'),
            $message,
            $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : ''
        );
        @file_put_contents(LOG_PATH . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
