<?php

declare(strict_types=1);

namespace ref\api\addonsmanager\tests;

use PHPUnit\Framework\TestCase;
use pocketmine\network\mcpe\protocol\types\Experiments;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use ReflectionClass;
use ref\api\addonsmanager\AddonsManager;
use ref\api\addonsmanager\builder\SimpleAddonsBuilder;
use ref\api\addonsmanager\Main;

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

        $resourceEntry = $manager->getResourcePackInfoEntries()[0];
        self::assertSame("aaaaaaaa-2222-4333-8444-555555555555", $resourceEntry->getPackId()->toString());
        self::assertSame($resources->getSize(), $resourceEntry->getSizeBytes());
        self::assertFalse($resourceEntry->isAddonPack());

        $behaviorEntry = $manager->getBehaviorPackInfoEntries()[0];
        self::assertTrue($behaviorEntry->isAddonPack());
        self::assertSame("bbbbbbbb-2222-4333-8444-555555555555", $manager->getBehaviorPackStackEntries()[0]->getPackId());

        $manager->unregister("AAAAAAAA-2222-4333-8444-555555555555");
        self::assertNull($manager->get("aaaaaaaa-2222-4333-8444-555555555555"));
        self::assertCount(0, $manager->getResourcePackInfoEntries());
        self::assertCount(0, $manager->getResourcePackStackEntries());
        self::assertCount(1, $manager->getBehaviorPackInfoEntries());
    }

    public function testExperimentsAreOverridden() : void{
        $result = Main::overrideExperiments(new Experiments(["scripting" => false, "other" => true], true));

        self::assertTrue($result->hasPreviouslyUsedExperiments());
        self::assertSame(true, $result->getExperiments()["scripting"]);
        self::assertSame(true, $result->getExperiments()["other"]);
        foreach(Main::OVERRIDDEN_EXPERIMENTS as $name => $enabled){
            self::assertSame($enabled, $result->getExperiments()[$name]);
        }
    }
}
