<?php

namespace BookInventory;

use RuntimeException;

class CsvExporter
{
    private const HEADERS = ['Title', 'Authors', 'ISBN', 'Classification', 'Age Range'];

    public function export(array $books, string $outputFile): int
    {
        $handle = fopen($outputFile, 'w');
        if ($handle === false) {
            throw new RuntimeException("Cannot open for writing: $outputFile");
        }

        fputcsv($handle, self::HEADERS);

        foreach ($books as $book) {
            fputcsv($handle, [
                $book['title']          ?? '',
                $book['authors']        ?? '',
                $book['isbn']           ?? '',
                $book['classification'] ?? '',
                $book['age_range']      ?? '',
            ]);
        }

        fclose($handle);

        return count($books);
    }
}
