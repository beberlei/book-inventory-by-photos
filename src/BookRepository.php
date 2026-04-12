<?php

namespace BookInventory;

use PDO;

class BookRepository
{
    private PDO $db;

    public function __construct(string $dbFile)
    {
        $this->db = new PDO("sqlite:{$dbFile}");
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('PRAGMA journal_mode=WAL');
        $this->createSchema();
    }

    private function createSchema(): void
    {
        $this->db->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS books (
                id            INTEGER  PRIMARY KEY AUTOINCREMENT,
                photo_id      TEXT     UNIQUE NOT NULL,
                photo_url     TEXT     NOT NULL,
                title         TEXT,
                authors       TEXT,
                isbn          TEXT,
                classification TEXT,
                age_range     TEXT,
                processed_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
                skipped       INTEGER  DEFAULT 0,
                skip_reason   TEXT
            )
        SQL);
    }

    public function isProcessed(string $photoId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM books WHERE photo_id = ?');
        $stmt->execute([$photoId]);

        return $stmt->fetchColumn() !== false;
    }

    public function saveBook(string $photoId, string $photoUrl, array $data): void
    {
        $stmt = $this->db->prepare(<<<SQL
            INSERT INTO books (photo_id, photo_url, title, authors, isbn, classification, age_range)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        SQL);
        $stmt->execute([
            $photoId,
            $photoUrl,
            $data['title'] ?? null,
            $data['authors'] ?? null,
            $data['isbn'] ?? null,
            $data['classification'] ?? null,
            $data['age_range'] ?? $data['age-range'] ?? null,
        ]);
    }

    public function saveSkipped(string $photoId, string $photoUrl, string $reason): void
    {
        $stmt = $this->db->prepare(<<<SQL
            INSERT INTO books (photo_id, photo_url, skipped, skip_reason)
            VALUES (?, ?, 1, ?)
        SQL);
        $stmt->execute([$photoId, $photoUrl, $reason]);
    }

    public function getBooks(): array
    {
        $stmt = $this->db->query(
            'SELECT * FROM books WHERE skipped = 0 ORDER BY title COLLATE NOCASE'
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getStats(): array
    {
        $total   = (int) $this->db->query('SELECT COUNT(*) FROM books')->fetchColumn();
        $skipped = (int) $this->db->query('SELECT COUNT(*) FROM books WHERE skipped = 1')->fetchColumn();

        return ['total' => $total, 'found' => $total - $skipped, 'skipped' => $skipped];
    }
}
