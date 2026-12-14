<?php

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** German is the source language: every key must exist in en, ev and fr. */
class TranslationParityTest extends TestCase
{
    private const LOCALES = ['en', 'ev', 'fr'];

    public function sourceFiles(): iterable
    {
        $files = glob(dirname(__DIR__, 3) . '/translations/*/*.de.yaml');
        $this->assertNotEmpty($files, 'no translation files found');
        foreach ($files as $file) {
            yield basename(dirname($file)) . '/' . basename($file) => [$file];
        }
    }

    /** @dataProvider sourceFiles */
    public function testEveryLocaleHasAllGermanKeys(string $germanFile): void
    {
        $keys = $this->flatten(Yaml::parseFile($germanFile));

        foreach (self::LOCALES as $locale) {
            $file = preg_replace('/\.de\.yaml$/', ".$locale.yaml", $germanFile);
            $this->assertFileExists($file);
            $missing = array_diff($keys, $this->flatten(Yaml::parseFile($file)));
            $this->assertSame([], array_values($missing), "$locale is missing keys of " . basename($germanFile));
        }
    }

    private function flatten($data, string $prefix = ''): array
    {
        $keys = [];
        foreach ((array) $data as $key => $value) {
            $path = $prefix . $key;
            if (is_array($value)) {
                $keys = array_merge($keys, $this->flatten($value, $path . '.'));
            } else {
                $keys[] = $path;
            }
        }

        return $keys;
    }
}
