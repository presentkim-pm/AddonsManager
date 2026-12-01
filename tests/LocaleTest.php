<?php

declare(strict_types=1);

namespace ref\api\addonsmanager\tests;

use PHPUnit\Framework\TestCase;

/** The locale files have the same keys, and the messages the command uses exist in them. */
final class LocaleTest extends TestCase{
    /** @return string[] */
    private static function keys(string $locale) : array{
        $data = parse_ini_file(dirname(__DIR__) . "/resources/locale/$locale.ini", false, INI_SCANNER_RAW);
        self::assertIsArray($data);
        return array_keys($data);
    }

    public function testSameKeys() : void{
        $eng = self::keys("eng");
        $kor = self::keys("kor");
        $generic = array_filter($kor, static fn(string $key) : bool => str_starts_with($key, "commands.generic."));
        self::assertSame([], array_diff($eng, $kor));
        self::assertSame([], array_diff(array_diff($kor, $generic), $eng));
    }

    public function testUsedKeysExist() : void{
        $source = file_get_contents(dirname(__DIR__) . "/src/AddonsCommand.php");
        self::assertIsString($source);
        preg_match_all('/"(addons\.[A-Za-z.]+)"/', $source, $matches);
        $keys = self::keys("eng");
        foreach(array_unique($matches[1]) as $key){
            self::assertContains($key, $keys, "$key is not in eng.ini");
        }
        self::assertContains("commands.addons.description", $keys);
    }
}
