<?php

declare(strict_types=1);

namespace Tests\Database;

use PHPUnit\Framework\TestCase;

/**
 * MySQL (PDO ohne Emulation) erlaubt einen benannten Platzhalter nur einmal pro Abfrage ("Invalid parameter number").
 * SQLite in den Tests akzeptiert Wiederholungen, deshalb prüft dieser Test den Quelltext: pro SQL-String muss
 * jeder :name eindeutig sein (für Wiederholungen :name1, :name2 verwenden).
 */
final class PlaceholderTest extends TestCase
{
    public function testNoNamedPlaceholderIsUsedTwiceInOneQuery(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'));
        $problems = [];

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all('/(["\'])\s*((?:SELECT|UPDATE|INSERT|DELETE)\b.*?)\1\s*[,);.]/s', (string) file_get_contents($file->getPathname()), $queries);

            foreach ($queries[2] as $query) {
                preg_match_all('/(?<![:\w]):([A-Za-z_][A-Za-z_0-9]*)/', $query, $found);

                foreach (array_keys(array_filter(array_count_values($found[1]), static fn (int $n): bool => $n > 1)) as $name) {
                    $problems[] = basename($file->getPathname()) . ": :$name";
                }
            }
        }

        self::assertSame([], $problems, 'Platzhalter mehrfach in einer Abfrage');
    }
}
