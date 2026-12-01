<?php

declare(strict_types=1);

namespace ref\api\addonsmanager\tests;

use PHPUnit\Framework\TestCase;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use ReflectionClass;
use ref\api\addonsmanager\AddonsManager;
use ref\api\addonsmanager\builder\SimpleAddonsBuilder;

use function array_keys;

final class AddonsManagerTest extends TestCase{

    private static function newManager() : AddonsManager{
        // The constructor scans the server's addons folder, which is not available here
        return (new ReflectionClass(AddonsManager::class))->newInstanceWithoutConstructor();
    }

    public function testRegisterAndUnregister() : void{
        $manager = self::newManager();
        $resources = (new SimpleAddonsBuilder(ResourcePackType::RESOURCES, "Res", uuid: "AAAAAAAA-2222-4333-8444-555555555555"))->string("a", "a")->build();
        $behaviors = (new SimpleAddonsBuilder(ResourcePackType::BEHAVIORS, "Beh", uuid: "bbbbbbbb-2222-4333-8444-555555555555"))->string("b", "b")->build();
        $manager->register($resources)->register($behaviors);

        self::assertSame($resources, $manager->get("aaaaaaaa-2222-4333-8444-555555555555"));
        self::assertSame($behaviors, $manager->get("BBBBBBBB-2222-4333-8444-555555555555"));
        self::assertCount(2, $manager->getAllAddons());

        self::assertSame(["aaaaaaaa-2222-4333-8444-555555555555"], array_keys($manager->getResourcePacks()));
        self::assertSame(["bbbbbbbb-2222-4333-8444-555555555555"], array_keys($manager->getBehaviorPacks()));

        $manager->unregister("AAAAAAAA-2222-4333-8444-555555555555");
        self::assertNull($manager->get("aaaaaaaa-2222-4333-8444-555555555555"));
        self::assertCount(0, $manager->getResourcePacks());
        self::assertCount(1, $manager->getBehaviorPacks());
    }

}
