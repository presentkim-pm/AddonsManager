<?php

declare(strict_types=1);

namespace ref\api\addonsmanager\tests;

use PHPUnit\Framework\TestCase;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use ReflectionClass;
use ref\api\addonsmanager\addons\DisabledAddonsStore;
use ref\api\addonsmanager\AddonsManager;
use ref\api\addonsmanager\builder\SimpleAddonsBuilder;

final class DisabledAddonsStoreTest extends TestCase{

    private string $dir;

    protected function setUp() : void{
        $this->dir = sys_get_temp_dir() . "/addonsmanager-store-" . bin2hex(random_bytes(6));
    }

    protected function tearDown() : void{
        foreach(glob($this->dir . "/*") ?: [] as $file){
            unlink($file);
        }
        if(is_dir($this->dir)){
            rmdir($this->dir);
        }
    }

    public function testSavedIdsAreReadAgain() : void{
        $path = $this->dir . "/disabled.json";
        $store = new DisabledAddonsStore($path);
        $store->setDisabled("AAAAAAAA-2222-4333-8444-555555555555", true);
        $store->setDisabled("bbbbbbbb-2222-4333-8444-555555555555", true);
        $store->setDisabled("bbbbbbbb-2222-4333-8444-555555555555", false);
        $store->save();

        $again = new DisabledAddonsStore($path);
        self::assertTrue($again->isDisabled("aaaaaaaa-2222-4333-8444-555555555555"));
        self::assertFalse($again->isDisabled("bbbbbbbb-2222-4333-8444-555555555555"));
    }

    public function testEmptyStoreRemovesTheFileAndTheFolder() : void{
        $path = $this->dir . "/disabled.json";
        $store = new DisabledAddonsStore($path);
        $store->setDisabled("aaaaaaaa-2222-4333-8444-555555555555", true);
        $store->save();
        self::assertFileExists($path);

        $store->setDisabled("aaaaaaaa-2222-4333-8444-555555555555", false);
        $store->save();
        self::assertFileDoesNotExist($path);
        self::assertDirectoryDoesNotExist($this->dir);
    }

    public function testBrokenFileIsIgnored() : void{
        mkdir($this->dir);
        file_put_contents($this->dir . "/disabled.json", "{not json");
        self::assertFalse((new DisabledAddonsStore($this->dir . "/disabled.json"))->isDisabled("x"));
    }

    public function testTurningAnAddonOffUnregistersIt() : void{
        $manager = (new ReflectionClass(AddonsManager::class))->newInstanceWithoutConstructor();
        $addons = (new SimpleAddonsBuilder(ResourcePackType::RESOURCES, "Res", uuid: "aaaaaaaa-2222-4333-8444-555555555555"))->string("a", "a")->build();
        $manager->register($addons);
        $reflection = new ReflectionClass(AddonsManager::class);
        $reflection->getProperty("folderAddons")->setValue($manager, ["aaaaaaaa-2222-4333-8444-555555555555" => $addons]);
        $reflection->getProperty("disabledStore")->setValue($manager, new DisabledAddonsStore($this->dir . "/disabled.json"));

        $result = $manager->setFolderAddonsEnabled(["AAAAAAAA-2222-4333-8444-555555555555" => false]);
        self::assertSame([$addons], $result["disabled"]);
        self::assertNull($manager->get("aaaaaaaa-2222-4333-8444-555555555555"));
        self::assertTrue($manager->isDisabled($addons));
        self::assertCount(1, $manager->getFolderAddons());
        self::assertFileExists($this->dir . "/disabled.json");

        $result = $manager->setFolderAddonsEnabled(["aaaaaaaa-2222-4333-8444-555555555555" => true]);
        self::assertSame([$addons], $result["enabled"]);
        self::assertSame($addons, $manager->get("aaaaaaaa-2222-4333-8444-555555555555"));
        self::assertFalse($manager->isDisabled($addons));
        self::assertFileDoesNotExist($this->dir . "/disabled.json");
    }
}
