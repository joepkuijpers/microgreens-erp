<?php
$dbPath = require __DIR__ . '/../config/database_path.php';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("PRAGMA foreign_keys=ON");

echo "DB: $dbPath\n";

$queries = [
"CREATE TABLE IF NOT EXISTS recall_events (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    event_code    TEXT    NOT NULL UNIQUE,
    initiated_at  TEXT    NOT NULL DEFAULT (datetime('now')),
    reason        TEXT    NOT NULL,
    status        TEXT    NOT NULL DEFAULT 'OPEN'
                  CHECK (status IN ('OPEN','CONTAINED','CLOSED')),
    initiated_by  INTEGER NOT NULL REFERENCES erp_users(id),
    closed_at     TEXT,
    created_at    TEXT    NOT NULL DEFAULT (datetime('now'))
)",
"CREATE TABLE IF NOT EXISTS recall_trace (
    id                    INTEGER PRIMARY KEY AUTOINCREMENT,
    recall_event_id       INTEGER NOT NULL REFERENCES recall_events(id),
    production_batch_id   INTEGER NOT NULL REFERENCES production_batches(id),
    direction             TEXT    NOT NULL
                          CHECK (direction IN ('BACKWARD','FORWARD')),
    trace_data            TEXT,
    created_at            TEXT    NOT NULL DEFAULT (datetime('now'))
)",
"CREATE INDEX IF NOT EXISTS idx_recall_trace_event
    ON recall_trace(recall_event_id, direction)"
];

foreach ($queries as $sql) {
    $db->exec($sql);
    echo "OK: " . substr(trim($sql), 0, 40) . "...\n";
}

echo "\nKlaar. Tabellen recall_events + recall_trace aangemaakt.\n";