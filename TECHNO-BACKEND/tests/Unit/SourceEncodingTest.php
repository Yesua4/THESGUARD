<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

// Text in PHP source (e.g. the "—" fallbacks) ends up in JSON responses;
// a file saved in a Windows code page instead of UTF-8 makes json_encode fail.
class SourceEncodingTest extends TestCase
{
    public function test_backend_source_files_are_valid_utf8(): void
    {
        $bad = [];
        foreach (['app', 'routes', 'config', 'database'] as $dir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . "/$dir"));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getExtension() === 'php' && !mb_check_encoding(file_get_contents($file->getPathname()), 'UTF-8')) {
                    $bad[] = $file->getPathname();
                }
            }
        }
        $this->assertSame([], $bad, 'Not valid UTF-8: ' . implode(', ', $bad));
    }
}
