<?php

/**            __   _____
 *  _ __ ___ / _| |_   _|__  __ _ _ __ ___
 * | '__/ _ \ |_    | |/ _ \/ _` | '_ ` _ \
 * | | |  __/  _|   | |  __/ (_| | | | | | |
 * |_|  \___|_|     |_|\___|\__,_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author  ref-team
 * @link    https://github.com/refteams
 *
 *  &   ／l、
 *    （ﾟ､ ｡ ７
 *   　\、ﾞ ~ヽ   *
 *   　じしf_, )ノ
 *
 * @noinspection PhpUnused
 */

declare(strict_types=1);

namespace ref\api\addonsmanager;

use kim\present\lib\command\completion\CompletionRegistry;
use kim\present\libmultilingual\traits\MultilingualPluginTrait;
use kim\present\register\resourcepack\ExperimentFlags;
use kim\present\register\resourcepack\ResourcePackRegister;
use kim\present\removeplugindatafolder\PluginDataFolderEraser;
use kim\present\utils\playsound\FeedbackPreferences;
use kim\present\utils\playsound\FirstUseHints;
use kim\present\utils\toast\Toast;
use kim\present\utils\toast\ToastUtils;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePackException;

use function array_keys;

final class Main extends PluginBase{
    use MultilingualPluginTrait;

    /** Experiments that add-ons usually need, turned on for every player */
    public const OVERRIDDEN_EXPERIMENTS = [
        "scripting" => true, // Additional Modding Capabilities
        "upcoming_creator_features" => true, // Upcoming Creator Features
        "gametest" => true, // Enable GameTest Framework
        "data_driven_items" => true, // Holiday Creator Features
        "experimental_molang_features" => true, // Experimental Molang Features
    ];

    /** The resource pack of this plugin (resources/pack) that draws the add-on list as an icon grid */
    private const RESOURCE_PACK = "pack";

    private AddonsManager $addonsManager;

    /** Whether the results are shown as toasts (the `toast` key of the config) */
    private bool $toast = false;

    protected function onLoad() : void{
        $this->addonsManager = AddonsManager::getInstance();
        PluginDataFolderEraser::erase($this);
    }

    protected function onEnable() : void{
        PluginDataFolderEraser::erase($this);
        $this->saveDefaultConfig();
        $this->toast = $this->getConfig()->get("toast", true) === true;
        if($this->toast){
            try{
                ToastUtils::register($this);
            }catch(ResourcePackException $e){
                // The phar was built without the pack of toast-utils: the results are shown on the action bar instead
                $this->getLogger()->warning("Could not register the toast resource pack, toasts fall back to the action bar: " . $e->getMessage());
            }
        }
        // Resource packs go to the server's resource pack stack, behavior packs and experiments to resourcepack-register,
        // which also removes them again when this plugin is disabled
        $this->addonsManager->attach($this);
        ExperimentFlags::enable($this, ...array_keys(self::OVERRIDDEN_EXPERIMENTS));
        $this->registerUiPack();
        CompletionRegistry::getInstance()->activate($this);
        $this->getServer()->getCommandMap()->register($this->getName(), AddonsCommand::create($this, $this->addonsManager));
        FeedbackPreferences::registerCommand($this);
    }

    /** Whether the results of the command are shown as toasts, which fall back to the action bar for the players without the pack */
    public function isToastEnabled() : bool{
        return $this->toast;
    }

    /**
     * Shows a toast with the translated title and body
     *
     * @param list<int|string> $bodyArgs
     */
    public function sendToast(Player $player, string $titleKey, string $bodyKey, array $bodyArgs, string $icon) : void{
        Toast::send(
            $player,
            $this->translate($titleKey, [], $player),
            $this->translate($bodyKey, $bodyArgs, $player),
            $icon
        );
    }

    /** Sends the UI pack to the players, which is not required: without it the forms are plain button lists */
    private function registerUiPack() : void{
        try{
            ResourcePackRegister::bindFromResource($this, self::RESOURCE_PACK);
        }catch(ResourcePackException|\InvalidArgumentException $e){
            $this->getLogger()->warning("Could not register the UI resource pack, the forms stay plain: " . $e->getMessage());
        }
    }

    /** Shows the action bar hint only the first time the player sees it, in every plugin */
    public function showFirstUseHint(Player $player, string $id, string $messageKey) : void{
        try{
            if(!FirstUseHints::once($player, "addonsmanager." . $id)){
                return;
            }
        }catch(\RuntimeException $e){
            $this->getLogger()->warning("Could not record the hint '$id': " . $e->getMessage());
            return;
        }
        $player->sendActionBarMessage($this->translate($messageKey, [], $player));
    }

    protected function onDisable() : void{
        $this->addonsManager->detach();
    }
}
