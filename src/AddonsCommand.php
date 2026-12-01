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

use kim\present\lib\command\BaseCommand;
use kim\present\lib\command\config\CommandConfigData;
use kim\present\lib\command\overload\NamedOverload;
use kim\present\lib\command\translator\ClosureMessageTranslator;
use kim\present\utils\closureform\BaseSelectForm;
use kim\present\utils\playsound\FeedbackSounds;
use pocketmine\command\CommandSender;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use pocketmine\player\Player;
use ref\api\addonsmanager\addons\Addons;

use function array_map;
use function count;
use function implode;
use function round;

/**
 * `/addons <list|reload>`, built with libcommand so that the clients autocomplete it.
 *
 * `list` opens a form for a player (and prints text for the console), `reload` loads the addons folder again and tells
 * the players that can use the command that the connected players need to rejoin.
 */
final class AddonsCommand{
    public const LABEL = "addons";
    public const PERMISSION = "addonsmanager.command";

    public const LIST = "list";
    public const RELOAD = "reload";

    private function __construct(
        private readonly Main $plugin,
        private readonly AddonsManager $addonsManager
    ){}

    public static function create(Main $plugin, AddonsManager $addonsManager) : BaseCommand{
        $self = new self($plugin, $addonsManager);
        $command = new BaseCommand(
            self::LABEL,
            $plugin,
            new CommandConfigData(self::LABEL, [
                "name" => "addons",
                "permission" => "op",
                "aliases" => [],
                "children" => [
                    self::LIST => ["name" => self::LIST, "aliases" => ["l"], "permission" => "op"],
                    self::RELOAD => ["name" => self::RELOAD, "aliases" => ["r"], "permission" => "op"]
                ]
            ]),
            new ClosureMessageTranslator($self->translateMessage(...))
        );
        // Keeps the permission of the plugin (declared in plugin.yml) instead of `addons.cmd`
        $command->setPermission(self::PERMISSION);

        $command->addOverload((new NamedOverload($command, self::LIST))->setHandler($self->list(...)));
        $command->addOverload((new NamedOverload($command, self::RELOAD))->setHandler($self->reload(...)));
        return $command;
    }

    /** @param array<int|string, string|int|float> $params */
    private function translateMessage(string $id, array $params, ?CommandSender $sender) : ?string{
        $translator = $this->plugin->getTranslator();
        // null makes libcommand use its own message for the ids this plugin does not know
        return $translator->getFallbackLanguage()->get($id) === null
            ? null
            : $translator->translate($id, $params, $sender);
    }

    /** @param array<int, string|int|float> $params */
    private function translate(CommandSender $sender, string $id, array $params = []) : string{
        return $this->plugin->translate($id, $params, $sender);
    }

    private function list(CommandSender $sender) : bool{
        if($sender instanceof Player){
            $this->openListForm($sender);
            return true;
        }

        $addonsList = $this->addonsManager->getAllAddons();
        if(count($addonsList) === 0){
            $sender->sendMessage($this->translate($sender, "addons.list.empty", [$this->addonsManager->getFolderPath()]));
        }else{
            $sender->sendMessage($this->translate($sender, "addons.list.header", [count($addonsList)]));
            foreach($addonsList as $addons){
                $sender->sendMessage($this->translate($sender, "addons.list.line", [
                    $addons->getName(),
                    $addons->getVersion(),
                    $this->typeName($sender, $addons),
                    round($addons->getSize() / 1024, 1),
                    $this->sourceName($sender, $addons),
                    $addons->getUuid()
                ]));
            }
        }
        foreach($this->addonsManager->getLoadErrors() as $name => $reason){
            $sender->sendMessage($this->translate($sender, "addons.list.error", [$name, $reason]));
        }
        return true;
    }

    private function openListForm(Player $player) : void{
        $addonsList = $this->addonsManager->getAllAddons();
        $loadErrors = $this->addonsManager->getLoadErrors();

        /** @var array<string, \Closure(Player, int) : void> $buttons */
        $buttons = [];
        foreach($addonsList as $addons){
            $label = $this->translate($player, "addons.form.list.button", [
                $addons->getName(),
                $addons->getVersion(),
                $this->sourceName($player, $addons)
            ]);
            while(isset($buttons[$label])){
                $label .= " ";
            }
            $buttons[$label] = function(Player $player) use ($addons) : void{
                $this->openDetailForm($player, $addons);
            };
        }
        if(count($loadErrors) > 0){
            $buttons[$this->translate($player, "addons.form.list.errors", [count($loadErrors)])] = function(Player $player) : void{
                $this->openErrorForm($player);
            };
        }

        $content = count($addonsList) === 0
            ? $this->translate($player, "addons.list.empty", [$this->addonsManager->getFolderPath()])
            : $this->translate($player, "addons.form.list.content", [count($addonsList)]);
        $player->sendForm(new BaseSelectForm(
            $this->translate($player, "addons.form.list.title"),
            $content,
            $buttons
        ));
        FeedbackSounds::open()->send($player);
    }

    private function openDetailForm(Player $player, Addons $addons) : void{
        $dependencies = $addons->getManifest()->dependencies ?? [];
        $dependencyLines = array_map(function($dependency) use ($player) : string{
            $loaded = $this->addonsManager->get($dependency->uuid);
            return $this->translate($player, $loaded === null ? "addons.form.detail.dependency.missing" : "addons.form.detail.dependency.loaded", [
                $loaded?->getName() ?? $dependency->uuid,
                implode(".", $dependency->version)
            ]);
        }, $dependencies);

        $content = $this->translate($player, "addons.form.detail.content", [
            $addons->getUuid(),
            $this->typeName($player, $addons),
            $addons->getVersion(),
            round($addons->getSize() / 1024, 1),
            $this->sourceName($player, $addons),
            count($dependencyLines) === 0
                ? $this->translate($player, "addons.form.detail.dependency.none")
                : "\n" . implode("\n", $dependencyLines)
        ]);

        $player->sendForm(new BaseSelectForm(
            $this->translate($player, "addons.form.detail.title", [$addons->getName()]),
            $content,
            [
                $this->translate($player, "addons.form.back") => function(Player $player) : void{
                    $this->openListForm($player);
                },
                $this->translate($player, "addons.form.close") => static function() : void{}
            ]
        ));
        FeedbackSounds::confirm()->send($player);
    }

    private function openErrorForm(Player $player) : void{
        $lines = [];
        foreach($this->addonsManager->getLoadErrors() as $name => $reason){
            $lines[] = $this->translate($player, "addons.form.errors.line", [$name, $reason]);
        }
        $player->sendForm(new BaseSelectForm(
            $this->translate($player, "addons.form.errors.title"),
            implode("\n", $lines),
            [
                $this->translate($player, "addons.form.back") => function(Player $player) : void{
                    $this->openListForm($player);
                },
                $this->translate($player, "addons.form.close") => static function() : void{}
            ]
        ));
        FeedbackSounds::warn()->send($player);
    }

    private function reload(CommandSender $sender) : bool{
        $failed = $this->addonsManager->reload();
        $sender->sendMessage($this->translate($sender, "addons.reload.success", [count($this->addonsManager->getAllAddons())]));
        if(count($failed) > 0){
            $sender->sendMessage($this->translate($sender, "addons.reload.failed", [count($failed), implode(", ", $failed)]));
        }
        if($sender instanceof Player){
            (count($failed) > 0 ? FeedbackSounds::error() : FeedbackSounds::success())->send($sender);
        }

        if(count($this->plugin->getServer()->getOnlinePlayers()) > 0){
            $sender->sendMessage($this->translate($sender, "addons.reload.rejoin"));
        }

        // The connected players keep the add-ons they received, so tell the ones who manage them
        foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
            if(!$player->hasPermission(self::PERMISSION)){
                continue;
            }
            $player->sendTitle(
                $this->translate($player, "addons.reload.notice.title"),
                $this->translate($player, "addons.reload.notice.subtitle"),
                10,
                80,
                20
            );
            $player->sendActionBarMessage($this->translate($player, "addons.reload.notice.actionbar"));
        }
        return true;
    }

    private function typeName(CommandSender $sender, Addons $addons) : string{
        $id = $addons->getType() === ResourcePackType::BEHAVIORS ? "addons.type.behavior" : "addons.type.resource";
        return $this->translate($sender, $addons->hasScripts() ? "$id.scripts" : $id);
    }

    private function sourceName(CommandSender $sender, Addons $addons) : string{
        return $this->translate($sender, $this->addonsManager->isFromFolder($addons) ? "addons.source.folder" : "addons.source.plugin");
    }
}
