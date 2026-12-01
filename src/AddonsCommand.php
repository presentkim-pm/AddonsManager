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

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\utils\InvalidCommandSyntaxException;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginOwned;
use pocketmine\utils\TextFormat;
use ref\api\addonsmanager\addons\Addons;

final class AddonsCommand extends Command implements PluginOwned{
    public function __construct(
        private readonly Main $plugin,
        private readonly AddonsManager $addonsManager
    ){
        parent::__construct("addons", "Lists or reloads the add-ons", "/addons <list|reload>");
        $this->setPermission("addonsmanager.command");
    }

    public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
        match(strtolower($args[0] ?? "")){
            "list", "l" => $this->list($sender),
            "reload", "r" => $this->reload($sender),
            default => throw new InvalidCommandSyntaxException()
        };
    }

    private function list(CommandSender $sender) : void{
        $addonsList = $this->addonsManager->getAllAddons();
        if(count($addonsList) === 0){
            $sender->sendMessage(TextFormat::YELLOW . "No add-ons are loaded. Put them into " . $this->addonsManager->getFolderPath());
            return;
        }

        $sender->sendMessage(TextFormat::GREEN . "Add-ons (" . count($addonsList) . "):");
        foreach($addonsList as $addons){
            $sender->sendMessage(self::formatAddons($addons, $this->addonsManager->isFromFolder($addons)));
        }
    }

    private function reload(CommandSender $sender) : void{
        $failed = $this->addonsManager->reload();
        $sender->sendMessage(
            TextFormat::GREEN . "Reloaded the addons folder: " . count($this->addonsManager->getAllAddons()) . " add-ons loaded"
        );
        if(count($failed) > 0){
            $sender->sendMessage(
                TextFormat::RED . count($failed) . " failed to load (see the console): " . implode(", ", $failed)
            );
        }
        if(count($this->plugin->getServer()->getOnlinePlayers()) > 0){
            $sender->sendMessage(TextFormat::YELLOW . "Players that are already connected need to rejoin to receive the changes.");
        }
    }

    private static function formatAddons(Addons $addons, bool $fromFolder) : string{
        $type = $addons->getType() === ResourcePackType::BEHAVIORS ? "behavior" : "resource";
        return TextFormat::GRAY . "- " . TextFormat::WHITE . $addons->getName()
            . TextFormat::GRAY . " v" . $addons->getVersion()
            . " [$type" . ($addons->hasScripts() ? ", scripts" : "") . "] "
            . round($addons->getSize() / 1024, 1) . "KB"
            . ($fromFolder ? "" : ", by plugin")
            . TextFormat::DARK_GRAY . " (" . $addons->getUuid() . ")";
    }

    public function getOwningPlugin() : Plugin{
        return $this->plugin;
    }
}
