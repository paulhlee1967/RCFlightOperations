<?php
/**
 * Weekly staff AMA expiring-soon digest.
 *
 * Settings live under System → Scheduled mail. The daily send_reminders.php
 * cron sends once per ISO week, on or after the configured weekday.
 */

require_once __DIR__ . '/installation_config.php';

/** Stale "sending" claims older than this may be reclaimed (seconds). */
const STAFF_AMA_DIGEST_STALE_CLAIM_SECONDS = 600;

function staff_ama_digest_weekday_label(int $weekday): string
{
    $labels = [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
    ];

    return $labels[$weekday] ?? 'Monday';
}

/**
 * ISO week key for idempotency, e.g. "2026-W41".
 */
function staff_ama_digest_week_key(?DateTimeInterface $when = null): string
{
    $when = $when ?? new DateTimeImmutable('now');

    return $when->format('o') . '-W' . $when->format('W');
}

/**
 * Whether $when is on or after the configured weekday inside its ISO week.
 * A later run the same week still sends if the preferred day was missed.
 */
function staff_ama_digest_is_send_day(PDO $pdo, ?DateTimeInterface $when = null): bool
{
    $when = $when ?? new DateTimeImmutable('now');

    return (int) $when->format('N') >= staff_ama_digest_weekday($pdo);
}

function staff_ama_digest_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `staff_ama_digest_deliveries` (
              `id` int unsigned NOT NULL AUTO_INCREMENT,
              `week` varchar(8) NOT NULL COMMENT 'ISO week YYYY-Www',
              `window_days` smallint unsigned NOT NULL DEFAULT 60,
              `recipients` text NOT NULL,
              `status` enum('claimed','sending','sent','failed') NOT NULL DEFAULT 'claimed',
              `error_message` text DEFAULT NULL,
              `sent_at` datetime DEFAULT NULL,
              `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_staff_ama_digest_week` (`week`),
              KEY `idx_staff_ama_digest_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
    }
}

function staff_ama_digest_lock_name(string $week): string
{
    return 'staff_ama_digest_' . preg_replace('/[^0-9W-]/', '', $week);
}

function staff_ama_digest_acquire_lock(PDO $pdo, string $week): bool
{
    $name = staff_ama_digest_lock_name($week);
    $stmt = $pdo->query('SELECT GET_LOCK(' . $pdo->quote($name) . ', 30)');

    return $stmt && (int) $stmt->fetchColumn() === 1;
}

function staff_ama_digest_release_lock(PDO $pdo, string $week): void
{
    $name = staff_ama_digest_lock_name($week);
    try {
        $pdo->query('SELECT RELEASE_LOCK(' . $pdo->quote($name) . ')');
    } catch (Throwable $e) {
    }
}

function staff_ama_digest_week_already_sent(PDO $pdo, string $week): bool
{
    staff_ama_digest_ensure_schema($pdo);
    try {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM staff_ama_digest_deliveries WHERE week = ? AND status = 'sent' LIMIT 1"
        );
        $stmt->execute([$week]);

        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Atomically claim this ISO week's send slot.
 * Returns the delivery row id when send should proceed, null when skipped.
 */
function staff_ama_digest_try_claim(
    PDO $pdo,
    string $week,
    int $windowDays,
    string $recipientsCsv,
    bool $force = false
): ?int {
    staff_ama_digest_ensure_schema($pdo);

    if (!staff_ama_digest_acquire_lock($pdo, $week)) {
        return null;
    }

    $deliveryId = null;
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT id, status, updated_at FROM staff_ama_digest_deliveries WHERE week = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$week]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $status = (string) ($row['status'] ?? '');
            $deliveryId = (int) $row['id'];

            if ($status === 'sent' && !$force) {
                $pdo->commit();
                staff_ama_digest_release_lock($pdo, $week);

                return null;
            }

            if ($status === 'sending' && !$force) {
                $updated = strtotime((string) ($row['updated_at'] ?? ''));
                $claimActive = $updated === false
                    || (time() - $updated) < STAFF_AMA_DIGEST_STALE_CLAIM_SECONDS;
                if ($claimActive) {
                    $pdo->commit();
                    staff_ama_digest_release_lock($pdo, $week);

                    return null;
                }
            }

            $pdo->prepare(
                "UPDATE staff_ama_digest_deliveries
                 SET window_days = ?, recipients = ?, status = 'sending', error_message = NULL, sent_at = NULL
                 WHERE id = ?"
            )->execute([$windowDays, $recipientsCsv, $deliveryId]);
        } else {
            $pdo->prepare(
                "INSERT INTO staff_ama_digest_deliveries (week, window_days, recipients, status)
                 VALUES (?, ?, ?, 'sending')"
            )->execute([$week, $windowDays, $recipientsCsv]);
            $deliveryId = (int) $pdo->lastInsertId();
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        staff_ama_digest_release_lock($pdo, $week);
        error_log('staff_ama_digest_try_claim failed: ' . $e->getMessage());

        return null;
    }

    staff_ama_digest_release_lock($pdo, $week);

    return $deliveryId > 0 ? $deliveryId : null;
}

function staff_ama_digest_mark_result(PDO $pdo, int $deliveryId, bool $success, ?string $error = null): void
{
    if ($deliveryId <= 0) {
        return;
    }

    staff_ama_digest_ensure_schema($pdo);
    try {
        if ($success) {
            $pdo->prepare(
                "UPDATE staff_ama_digest_deliveries
                 SET status = 'sent', error_message = NULL, sent_at = NOW()
                 WHERE id = ?"
            )->execute([$deliveryId]);
        } else {
            $pdo->prepare(
                "UPDATE staff_ama_digest_deliveries
                 SET status = 'failed', error_message = ?
                 WHERE id = ?"
            )->execute([$error, $deliveryId]);
        }
    } catch (Throwable $e) {
        error_log('staff_ama_digest_mark_result failed: ' . $e->getMessage());
    }
}
