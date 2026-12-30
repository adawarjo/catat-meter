<?php
namespace App\Core;

final class Migrator
{
    /** Add tariff snapshots required by newer releases to existing installations. */
    public static function ensureReadingTariffSnapshots(): void
    {
        $db = DB::p();
        $columns = $db->query('SHOW COLUMNS FROM meter_readings')->fetchAll(\PDO::FETCH_COLUMN);
        if (!in_array('factor_percent', $columns, true)) {
            $db->exec('ALTER TABLE meter_readings ADD factor_percent DECIMAL(5,2) NOT NULL DEFAULT 80 AFTER tariff_tda');
        }
        if (!in_array('contribution_percent', $columns, true)) {
            $db->exec('ALTER TABLE meter_readings ADD contribution_percent DECIMAL(5,2) NOT NULL DEFAULT 15 AFTER factor_percent');
        }
        // Older online forms posted an empty string instead of NULL. A unique
        // index permits many NULL values but only one empty string.
        $db->exec("UPDATE meter_readings SET client_uuid = NULL WHERE client_uuid = ''");
        $db->exec("CREATE TABLE IF NOT EXISTS payment_batches (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, year SMALLINT NOT NULL, semester TINYINT NOT NULL, amount DECIMAL(14,2) NOT NULL, paid_at DATE NOT NULL, receipt_no VARCHAR(80) NOT NULL UNIQUE, note VARCHAR(255) NOT NULL DEFAULT '', recorded_by BIGINT UNSIGNED NOT NULL, cancelled_at DATETIME NULL, cancelled_by BIGINT UNSIGNED NULL, cancel_reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(year,semester), FOREIGN KEY(recorded_by) REFERENCES users(id), FOREIGN KEY(cancelled_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB");
        $batchColumns = $db->query('SHOW COLUMNS FROM payment_batches')->fetchAll(\PDO::FETCH_COLUMN);
        if (!in_array('cancelled_at', $batchColumns, true)) $db->exec('ALTER TABLE payment_batches ADD cancelled_at DATETIME NULL');
        if (!in_array('cancelled_by', $batchColumns, true)) $db->exec('ALTER TABLE payment_batches ADD cancelled_by BIGINT UNSIGNED NULL');
        if (!in_array('cancel_reason', $batchColumns, true)) $db->exec('ALTER TABLE payment_batches ADD cancel_reason VARCHAR(255) NULL');
        $db->exec("CREATE TABLE IF NOT EXISTS payment_allocations (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, batch_id BIGINT UNSIGNED NOT NULL, bill_id BIGINT UNSIGNED NOT NULL, amount DECIMAL(14,2) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_batch_bill(batch_id,bill_id), INDEX(bill_id), FOREIGN KEY(batch_id) REFERENCES payment_batches(id) ON DELETE CASCADE, FOREIGN KEY(bill_id) REFERENCES semester_bills(id)) ENGINE=InnoDB");
    }
}

