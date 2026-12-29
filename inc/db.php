<?php
// SQLite store for quote requests, 3D designs, newsletter sign-ups and admin users.

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . DATA_DIR . '/site.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('CREATE TABLE IF NOT EXISTS quotes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        created_at TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT "new",
        name TEXT NOT NULL,
        company TEXT,
        email TEXT NOT NULL,
        phone TEXT,
        role TEXT,
        project_type TEXT,
        location TEXT,
        cfm INTEGER,
        timeline TEXT,
        details TEXT,
        design_json TEXT,
        source_page TEXT,
        notes TEXT,
        ip TEXT,
        held INTEGER NOT NULL DEFAULT 0
    )');
    // held = 1: stopped as spam and never sent on. Added Dec 2026, so older databases need the column.
    if (!in_array('held', array_column($pdo->query('PRAGMA table_info(quotes)')->fetchAll(), 'name'), true)) {
        try {
            $pdo->exec('ALTER TABLE quotes ADD COLUMN held INTEGER NOT NULL DEFAULT 0');
        } catch (PDOException $e) {
            if (!str_contains($e->getMessage(), 'duplicate column')) { // another request added it first
                throw $e;
            }
        }
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS subscribers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        created_at TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS admins (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        created_at TEXT NOT NULL
    )');
    return $pdo;
}
