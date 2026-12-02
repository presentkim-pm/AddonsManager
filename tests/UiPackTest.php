<?php

declare(strict_types=1);

namespace ref\api\addonsmanager\tests;

use PHPUnit\Framework\TestCase;
use ref\api\addonsmanager\form\IconSelectForm;

use function dirname;
use function file_get_contents;
use function json_decode;
use function preg_match;
use function preg_replace;

final class UiPackTest extends TestCase{

    private string $pack;

    protected function setUp() : void{
        $this->pack = dirname(__DIR__) . "/resources/pack/";
    }

    /** @return array<string, mixed> */
    private function json(string $file) : array{
        $contents = file_get_contents($this->pack . $file);
        self::assertIsString($contents);
        // The UI files have // comment lines
        $contents = preg_replace('/^\s*\/\/.*$/m', "", $contents);
        self::assertIsString($contents);
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        return $decoded;
    }

    /** @return int[] */
    private static function pluginVersion() : array{
        preg_match('/^version:\s*(\d+)\.(\d+)\.(\d+)\s*$/m', (string) file_get_contents(dirname(__DIR__) . "/plugin.yml"), $m);
        return [(int) $m[1], (int) $m[2], (int) $m[3]];
    }

    public function testManifestVersionFollowsThePlugin() : void{
        $manifest = $this->json("manifest.json");
        $uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';
        self::assertMatchesRegularExpression($uuid, $manifest["header"]["uuid"]);
        self::assertMatchesRegularExpression($uuid, $manifest["modules"][0]["uuid"]);
        self::assertNotSame($manifest["header"]["uuid"], $manifest["modules"][0]["uuid"]);
        self::assertSame("resources", $manifest["modules"][0]["type"]);
        self::assertSame(self::pluginVersion(), $manifest["header"]["version"]);
        self::assertSame(self::pluginVersion(), $manifest["modules"][0]["version"]);
    }

    public function testUiFilesParse() : void{
        self::assertSame(["ui/addonsmanager.json"], $this->json("ui/_ui_defs.json")["ui_defs"]);
        self::assertNotEmpty($this->json("ui/addonsmanager.json"));
        self::assertNotEmpty($this->json("ui/server_form.json"));
    }

    public function testTitleMarkerIsTheSameInThePackAndThePlugin() : void{
        $marker = IconSelectForm::TITLE_MARKER;
        foreach(["ui/server_form.json", "ui/addonsmanager.json"] as $file){
            self::assertStringContainsString("'$marker'", (string) file_get_contents($this->pack . $file), $file);
        }
        // Every character is a formatting code, so the title looks normal without the pack
        self::assertMatchesRegularExpression('/^(§[a-z0-9])+$/', $marker);
    }

    public function testVanillaLongFormIsWrappedNotRedefined() : void{
        $ui = $this->json("ui/server_form.json");
        self::assertArrayNotHasKey("long_form", $ui);
        self::assertSame(
            "@server_form.presentkim_hideable_long_form",
            $ui["main_screen_content/server_form_factory"]["control_ids"]["long_form"]
        );
        self::assertSame(
            "long_form@server_form.long_form",
            array_key_first($ui["presentkim_hideable_long_form"]["controls"][0])
        );
    }

    public function testIconTexturesExist() : void{
        foreach([
            IconSelectForm::ICON_RESOURCE,
            IconSelectForm::ICON_BEHAVIOR,
            IconSelectForm::ICON_SCRIPT,
            IconSelectForm::ICON_ERROR
        ] as $icon){
            self::assertFileExists($this->pack . $icon . ".png");
        }
    }
}
