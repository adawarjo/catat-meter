<?php
namespace App\Core;

final class Migrator
{
    /** Add tariff snapshots required by newer releases to existing installations. */
    public static function ensureReadingTariffSnapshots(): void
    {
        $db = DB::p();
        $db->exec("CREATE TABLE IF NOT EXISTS user_menu_permissions (user_id BIGINT UNSIGNED NOT NULL, menu_key VARCHAR(40) NOT NULL, allowed TINYINT(1) NOT NULL DEFAULT 1, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(user_id,menu_key), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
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
        if (!in_array('invoice_no', $batchColumns, true)) $db->exec('ALTER TABLE payment_batches ADD invoice_no VARCHAR(80) NULL UNIQUE AFTER receipt_no');
        $db->exec("UPDATE payment_batches SET invoice_no = CONCAT('INV-', year, '-S', semester, '-', LPAD(id, 4, '0')) WHERE invoice_no IS NULL");
        $db->exec("CREATE TABLE IF NOT EXISTS payment_allocations (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, batch_id BIGINT UNSIGNED NOT NULL, bill_id BIGINT UNSIGNED NOT NULL, amount DECIMAL(14,2) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_batch_bill(batch_id,bill_id), INDEX(bill_id), FOREIGN KEY(batch_id) REFERENCES payment_batches(id) ON DELETE CASCADE, FOREIGN KEY(bill_id) REFERENCES semester_bills(id)) ENGINE=InnoDB");
        $tariffColumns = $db->query('SHOW COLUMNS FROM tariff_settings')->fetchAll(\PDO::FETCH_COLUMN);
        if (!in_array('regulation_basis', $tariffColumns, true)) {
            $db->exec("ALTER TABLE tariff_settings ADD regulation_basis VARCHAR(500) NOT NULL DEFAULT '' AFTER note");
        }
        // Newer releases combine all Watermeter/Flowmeter bills into one collective bill per semester.
        $collectiveExists = $db->query("SHOW TABLES LIKE 'semester_collective_bills'")->fetchColumn();
        $db->exec("CREATE TABLE IF NOT EXISTS semester_collective_bills (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, year SMALLINT NOT NULL, semester TINYINT NOT NULL, total_usage DECIMAL(12,2) NOT NULL, bill_amount DECIMAL(14,2) NOT NULL, status ENUM('draft','finalized') NOT NULL DEFAULT 'draft', finalized_by BIGINT UNSIGNED NULL, finalized_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_collective_bill(year,semester), FOREIGN KEY(finalized_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB");
        $legacyCorrections = $db->query("SHOW TABLES LIKE 'meter_reading_corrections'")->fetchColumn();
        $sizeCorrections = $db->query("SHOW TABLES LIKE 'watermeter_size_corrections'")->fetchColumn();
        $db->exec("CREATE TABLE IF NOT EXISTS watermeter_size_corrections (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, year SMALLINT NOT NULL, semester TINYINT NOT NULL, size_inch VARCHAR(12) NOT NULL, usage_m3 DECIMAL(12,2) NOT NULL, note VARCHAR(500) NOT NULL, corrected_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_watermeter_size_correction(year,semester,size_inch), FOREIGN KEY(corrected_by) REFERENCES users(id)) ENGINE=InnoDB");
        $monthlyCorrections = $db->query("SHOW TABLES LIKE 'watermeter_month_corrections'")->fetchColumn();
        $db->exec("CREATE TABLE IF NOT EXISTS watermeter_month_corrections (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, year SMALLINT NOT NULL, month TINYINT UNSIGNED NOT NULL, size_inch VARCHAR(12) NOT NULL, usage_m3 DECIMAL(12,2) NOT NULL, note VARCHAR(500) NOT NULL, corrected_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_watermeter_month_correction(year,month,size_inch), FOREIGN KEY(corrected_by) REFERENCES users(id)) ENGINE=InnoDB");
        if (!$monthlyCorrections && ($sizeCorrections || $legacyCorrections)) {
            $legacy = $db->query('SELECT year,semester,size_inch,usage_m3,note,corrected_by FROM watermeter_size_corrections')->fetchAll(\PDO::FETCH_ASSOC);
            $insert = $db->prepare('INSERT IGNORE INTO watermeter_month_corrections(year,month,size_inch,usage_m3,note,corrected_by) VALUES(?,?,?,?,?,?)');
            foreach ($legacy as $correction) {
                $year = (int)$correction['year']; $semester = (int)$correction['semester']; $size = (string)$correction['size_inch'];
                $periods = [];
                if ($semester === 1) { $periods[] = sprintf('%04d-12', $year - 1); for ($month = 1; $month <= 5; $month++) $periods[] = sprintf('%04d-%02d', $year, $month); }
                else { for ($month = 6; $month <= 11; $month++) $periods[] = sprintf('%04d-%02d', $year, $month); }
                $placeholders = implode(',', array_fill(0, count($periods), '?'));
                $q = $db->prepare("SELECT r.reading_year,r.reading_month,SUM(r.usage_m3) raw_usage,SUM(r.condition_status='rusak') damaged_count FROM meter_readings r JOIN meters m ON m.id=r.meter_id WHERE m.code LIKE 'WM%' AND m.size_inch=? AND CONCAT(r.reading_year,'-',LPAD(r.reading_month,2,'0')) IN ($placeholders) GROUP BY r.reading_year,r.reading_month ORDER BY r.reading_year,r.reading_month");
                $q->execute(array_merge([$size], $periods)); $months = $q->fetchAll(\PDO::FETCH_ASSOC); $damaged = []; $untouched = 0.0;
                foreach ($months as $monthRow) { $key = (int)$monthRow['reading_year'].'-'.(int)$monthRow['reading_month']; if ((int)$monthRow['damaged_count'] > 0) $damaged[$key] = (float)$monthRow['raw_usage']; else $untouched += (float)$monthRow['raw_usage']; }
                if (!$damaged) continue;
                $target = round((float)$correction['usage_m3'] - $untouched, 2); if ($target < 0) continue;
                $weight = array_sum($damaged); $remaining = $target; $keys = array_keys($damaged);
                foreach ($keys as $index => $key) { [$readingYear, $readingMonth] = array_map('intval', explode('-', $key)); $value = $index === count($keys) - 1 ? $remaining : ($weight > 0 ? round($target * $damaged[$key] / $weight, 2) : round($target / count($keys), 2)); $remaining = round($remaining - $value, 2); $insert->execute([$readingYear,$readingMonth,$size,$value,(string)$correction['note'],(int)$correction['corrected_by']]); }
            }
        }
        if (!$sizeCorrections && $legacyCorrections) {
            $db->exec("INSERT INTO watermeter_size_corrections(year,semester,size_inch,usage_m3,note,corrected_by) SELECT CASE WHEN r.reading_month=12 THEN r.reading_year+1 ELSE r.reading_year END,CASE WHEN r.reading_month=12 OR r.reading_month<=5 THEN 1 ELSE 2 END,m.size_inch,SUM(CASE WHEN r.condition_status='rusak' AND c.id IS NOT NULL THEN c.usage_m3 ELSE r.usage_m3 END),MAX(c.note),MAX(c.corrected_by) FROM meter_readings r JOIN meters m ON m.id=r.meter_id LEFT JOIN meter_reading_corrections c ON c.reading_id=r.id WHERE m.code LIKE 'WM%' GROUP BY CASE WHEN r.reading_month=12 THEN r.reading_year+1 ELSE r.reading_year END,CASE WHEN r.reading_month=12 OR r.reading_month<=5 THEN 1 ELSE 2 END,m.size_inch HAVING COUNT(c.id)>0");
        }
        if (!$collectiveExists) {
            // Backfill already-finalized per-meter bills so existing data keeps working with the collective flow.
            $db->exec("INSERT INTO semester_collective_bills(year,semester,total_usage,bill_amount,status,finalized_by,finalized_at) SELECT b.year,b.semester,SUM(b.total_usage),SUM(b.bill_amount),'finalized',MAX(b.finalized_by),MAX(b.finalized_at) FROM semester_bills b JOIN meters m ON m.id=b.meter_id WHERE b.status='finalized' AND (m.code LIKE 'WM%' OR m.code LIKE 'FM%') GROUP BY b.year,b.semester ON DUPLICATE KEY UPDATE id=id");
        }
    }
}
