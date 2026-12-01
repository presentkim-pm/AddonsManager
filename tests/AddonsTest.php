<?php

declare(strict_types=1);

namespace ref\api\addonsmanager\tests;

use PHPUnit\Framework\TestCase;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use pocketmine\resourcepacks\ResourcePackException;
use ref\api\addonsmanager\addons\Addons;
use ref\api\addonsmanager\builder\SimpleAddonsBuilder;
use ZipArchive;

final class AddonsTest extends TestCase{

    private const UUID = "11111111-2222-4333-8444-555555555555";

    private static function manifest(string $moduleType = "resources", string $uuid = self::UUID) : string{
        return <<<JSON
        {
            // comments are allowed in manifest files
            "format_version": 2,
            "header": {"name": "Test", "uuid": "$uuid", "version": [1, 2, 3], "min_engine_version": [1, 16, 0]},
            "modules": [{"type": "$moduleType", "uuid": "$uuid", "version": [1, 0, 0]}],
        }
        JSON;
    }

    public function testResourcePack() : void{
        $addons = new Addons(["manifest.json" => self::manifest(), "texts/en_US.lang" => "a=b"]);

        self::assertSame(ResourcePackType::RESOURCES, $addons->getType());
        self::assertSame(self::UUID, $addons->getUuid());
        self::assertSame("1.2.3", $addons->getVersion());
        self::assertSame("Test", $addons->getName());
        self::assertFalse($addons->hasScripts());
        self::assertSame(["manifest.json", "texts/en_US.lang"], $addons->getFileList());
        self::assertSame("a=b", $addons->getFile("texts/en_US.lang"));
    }

    public function testBehaviorPackWithScripts() : void{
        $addons = new Addons(["manifest.json" => self::manifest("data")]);
        self::assertSame(ResourcePackType::BEHAVIORS, $addons->getType());
        self::assertFalse($addons->hasScripts());

        $script = str_replace('"modules": [', '"modules": [{"type": "script", "uuid": "' . self::UUID . '", "version": [1, 0, 0]}, ', self::manifest("data"));
        $addons = new Addons(["manifest.json" => $script]);
        self::assertSame(ResourcePackType::BEHAVIORS, $addons->getType());
        self::assertTrue($addons->hasScripts());
    }

    public function testSizeMatchesTheArchiveThatIsSent() : void{
        $addons = new Addons(["manifest.json" => self::manifest(), "a.txt" => str_repeat("a", 5000)]);
        $all = $addons->getChunk(0, $addons->getSize() + 100);

        self::assertSame($addons->getSize(), strlen($all));
        self::assertSame($addons->getSha256(), hash("sha256", $all, true));
        self::assertSame(substr($all, 10, 20), $addons->getChunk(10, 20));

        $path = tempnam(sys_get_temp_dir(), "addons-test");
        self::assertIsString($path);
        file_put_contents($path, $all);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path));
        self::assertNotFalse($zip->locateName("a.txt"));
        self::assertSame(str_repeat("a", 5000), $zip->getFromName("a.txt"));
        $zip->close();
        unlink($path);
    }

    public function testIsAResourcePackWithLowercaseId() : void{
        $addons = new Addons(["manifest.json" => self::manifest()]);
        self::assertInstanceOf(\pocketmine\resourcepacks\ResourcePack::class, $addons);
        self::assertSame(strtolower($addons->getUuid()), $addons->getPackId());
        self::assertSame($addons->getSize(), $addons->getPackSize());
        self::assertSame($addons->getVersion(), $addons->getPackVersion());
        self::assertSame($addons->getChunk(0, 10), $addons->getPackChunk(0, 10));

        $this->expectException(\InvalidArgumentException::class);
        $addons->getPackChunk($addons->getSize(), 10);
    }

    public function testArchiveIsDeterministic() : void{
        $files = ["manifest.json" => self::manifest(), "a.txt" => "a"];
        self::assertSame((new Addons($files))->getSha256(), (new Addons($files))->getSha256());
    }

    public function testMeaninglessUuidsAreGenerated() : void{
        $zero = "00000000-0000-0000-0000-000000000000";
        $addons = new Addons(["manifest.json" => self::manifest("resources", $zero)]);

        self::assertNotSame($zero, $addons->getUuid());
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $addons->getUuid());
        self::assertSame($addons->getUuid(), (new Addons(["manifest.json" => self::manifest("resources", $zero)]))->getUuid());
        self::assertNotSame($zero, $addons->getManifest()->modules[0]->uuid);
    }

    public function testInvalidAddons() : void{
        foreach([
            "no manifest" => [[]],
            "bad module" => [["manifest.json" => self::manifest("skin_pack")]],
            "bad uuid" => [["manifest.json" => self::manifest("resources", "not-a-uuid")]],
            "bad json" => [["manifest.json" => "{\"format_version\": 2, \"unknown\": 1}"]],
        ] as [$files]){
            try{
                new Addons($files);
                self::fail("ResourcePackException expected");
            }catch(ResourcePackException){
                self::assertTrue(true);
            }
        }
    }

    public function testBuilder() : void{
        $addons = (new SimpleAddonsBuilder(ResourcePackType::BEHAVIORS, "Built", "desc", self::UUID, [2, 0, 1]))
            ->json("items/a.json", ["x" => "a/b", "y" => "한글"])
            ->string("b.txt", "b")
            ->build();

        self::assertSame(ResourcePackType::BEHAVIORS, $addons->getType());
        self::assertSame("2.0.1", $addons->getVersion());
        self::assertSame('{"x":"a/b","y":"한글"}', $addons->getFile("items/a.json"));
        self::assertSame("Built", $addons->getManifest()->header->name);
    }

    public function testBuilderRejectsOtherTypes() : void{
        $this->expectException(ResourcePackException::class);
        new SimpleAddonsBuilder(ResourcePackType::SKINS, "x");
    }
}
