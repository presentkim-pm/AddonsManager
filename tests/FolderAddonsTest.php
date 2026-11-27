<?php

declare(strict_types=1);

namespace ref\api\addonsmanager\tests;

use PHPUnit\Framework\TestCase;
use pocketmine\resourcepacks\ResourcePackException;
use ref\api\addonsmanager\addons\FolderAddons;
use ref\api\addonsmanager\addons\ZippedAddons;
use ZipArchive;

final class FolderAddonsTest extends TestCase{
    private const MANIFEST = '{"format_version":2,"header":{"name":"F","uuid":"11111111-2222-4333-8444-555555555555","version":[1,0,0],"min_engine_version":[1,16,0]},"modules":[{"type":"resources","uuid":"22222222-2222-4333-8444-555555555555","version":[1,0,0]}]}';

    private string $dir;

    protected function setUp() : void{
        $this->dir = sys_get_temp_dir() . "/addons-test-" . bin2hex(random_bytes(4));
        mkdir($this->dir . "/pack/textures", 0777, true);
        file_put_contents($this->dir . "/pack/manifest.json", self::MANIFEST);
        file_put_contents($this->dir . "/pack/textures/a.txt", "a");
    }

    protected function tearDown() : void{
        foreach(["/pack/textures/a.txt", "/pack/manifest.json", "/pack.zip"] as $file){
            @unlink($this->dir . $file);
        }
        @rmdir($this->dir . "/pack/textures");
        @rmdir($this->dir . "/pack");
        @rmdir($this->dir);
    }

    public function testFolderAddons() : void{
        $addons = new FolderAddons($this->dir . "/pack");

        self::assertSame("11111111-2222-4333-8444-555555555555", $addons->getUuid());
        self::assertEqualsCanonicalizing(["manifest.json", "textures/a.txt"], $addons->getFileList());
        self::assertSame("a", $addons->getFile("textures/a.txt"));
    }

    public function testZippedAddons() : void{
        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->dir . "/pack.zip", ZipArchive::CREATE));
        $zip->addEmptyDir("textures");
        $zip->addFromString("manifest.json", self::MANIFEST);
        $zip->addFromString("textures/a.txt", "a");
        $zip->close();

        $addons = new ZippedAddons($this->dir . "/pack.zip");
        self::assertEqualsCanonicalizing(["manifest.json", "textures/a.txt"], $addons->getFileList());
        self::assertSame("a", $addons->getFile("textures/a.txt"));
    }

    public function testMissingPaths() : void{
        try{
            new FolderAddons($this->dir . "/missing");
            self::fail("ResourcePackException expected");
        }catch(ResourcePackException){
            self::assertTrue(true);
        }
        $this->expectException(ResourcePackException::class);
        new ZippedAddons($this->dir . "/missing.zip");
    }
}
