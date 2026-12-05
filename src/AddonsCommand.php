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
use pocketmine\permission\PermissionManager;
use pocketmine\player\Player;
use ref\api\addonsmanager\addons\Addons;
use ref\api\addonsmanager\form\IconSelectForm;
use ref\api\addonsmanager\form\ToggleAddonsForm;

use function array_filter;
use function array_map;
use function array_merge;
use function array_values;
use function count;
use function implode;
use function round;
use function strtolower;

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
    public const MANAGE = "manage";
    public const HELP = "help";

    private const ICON_RELOAD = "textures/items/book_enchanted";
    private const ICON_FAILED = "textures/items/book_written";
    private const ICON_MANAGE = "textures/items/book_writable";
    private const ICON_NOTICE = "textures/items/book_normal";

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
                    self::RELOAD => ["name" => self::RELOAD, "aliases" => ["r"], "permission" => "op"],
                    self::MANAGE => ["name" => self::MANAGE, "aliases" => ["m"], "permission" => "op"],
                    self::HELP => ["name" => self::HELP, "aliases" => ["h"], "permission" => "op"]
                ]
            ]),
            new ClosureMessageTranslator($self->translateMessage(...))
        );
        // Keeps the permission of the plugin (declared in plugin.yml) instead of `addons.cmd`
        $command->setPermission(self::PERMISSION);
        // PocketMine no longer reads `children` from plugin.yml: whoever has the permission of the command can use every
        // sub command, so the sub command permissions are added as its children here
        $parent = PermissionManager::getInstance()->getPermission(self::PERMISSION);
        foreach(["list", "reload"] as $child){
            $parent?->addChild(self::PERMISSION . "." . $child, true);
        }

        $command->addOverload((new NamedOverload($command, self::LIST))->setHandler($self->list(...)));
        $command->addOverload((new NamedOverload($command, self::RELOAD))->setHandler($self->reload(...)));
        $command->addOverload((new NamedOverload($command, self::MANAGE))->setHandler($self->manage(...)));
        $command->enableHelp();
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
        $disabledList = array_values(array_filter(
            $this->addonsManager->getFolderAddons(),
            fn(Addons $addons) : bool => $this->addonsManager->isDisabled($addons)
        ));
        $loadErrors = $this->addonsManager->getLoadErrors();

        $total = count($addonsList) + count($disabledList);
        $content = $total === 0
            ? $this->translate($player, "addons.list.empty", [$this->addonsManager->getFolderPath()])
            : $this->translate($player, "addons.form.list.content", [$total]);
        // An icon grid with the resource pack of this plugin, a plain button list without it
        $form = new IconSelectForm($this->translate($player, "addons.form.list.title"), $content);
        foreach(array_merge($addonsList, $disabledList) as $addons){
            $form->addButton(
                $this->translate($player, $this->addonsManager->isDisabled($addons) ? "addons.form.list.button.off" : "addons.form.list.button", [
                    $addons->getName(),
                    $addons->getVersion(),
                    $this->typeName($player, $addons)
                ]),
                $this->iconOf($addons),
                function(Player $player) use ($addons) : void{
                    $this->openDetailForm($player, $addons);
                }
            );
        }
        if(count($loadErrors) > 0){
            $form->addButton(
                $this->translate($player, "addons.form.list.errors", [count($loadErrors)]),
                IconSelectForm::ICON_ERROR,
                function(Player $player) : void{
                    $this->openErrorForm($player);
                }
            );
        }

        $player->sendForm($form);
        FeedbackSounds::open()->send($player);
        $this->plugin->showFirstUseHint($player, "list", "addons.hint.manage");
    }

    private function iconOf(Addons $addons) : string{
        if($addons->getType() === ResourcePackType::RESOURCES){
            return IconSelectForm::ICON_RESOURCE;
        }
        return $addons->hasScripts() ? IconSelectForm::ICON_SCRIPT : IconSelectForm::ICON_BEHAVIOR;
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
            $this->sourceName($player, $addons) . ($this->addonsManager->isDisabled($addons) ? $this->translate($player, "addons.form.detail.off") : ""),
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
        $loaded = count($this->addonsManager->getAllAddons());
        if($sender instanceof Player && $this->plugin->isToastEnabled()){
            // The toast tells the result and that the connected players must rejoin, the failed files stay in the chat
            $this->plugin->sendToast(
                $sender,
                "addons.reload.toast.title",
                count($failed) > 0 ? "addons.reload.toast.failed" : "addons.reload.toast.success",
                [$loaded, count($failed)],
                count($failed) > 0 ? self::ICON_FAILED : self::ICON_RELOAD
            );
            if(count($failed) > 0){
                $sender->sendMessage($this->translate($sender, "addons.reload.failed", [count($failed), implode(", ", $failed)]));
            }
        }else{
            $sender->sendMessage($this->translate($sender, "addons.reload.success", [$loaded]));
            if(count($failed) > 0){
                $sender->sendMessage($this->translate($sender, "addons.reload.failed", [count($failed), implode(", ", $failed)]));
            }
        }
        if($sender instanceof Player){
            (count($failed) > 0 ? FeedbackSounds::error() : FeedbackSounds::success())->send($sender);
        }

        $this->notifyRejoin($sender, "reload");
        return true;
    }

    /** Tells the sender and the players that manage the add-ons that the connected players must rejoin */
    private function notifyRejoin(CommandSender $sender, string $noticeKey) : void{
        $toast = $this->plugin->isToastEnabled();
        // A player sender is told by the toast of the result
        if(count($this->plugin->getServer()->getOnlinePlayers()) > 0 && !($toast && $sender instanceof Player)){
            $sender->sendMessage($this->translate($sender, "addons.reload.rejoin"));
        }

        // The connected players keep the add-ons they received, so tell the ones who manage them
        foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
            if(!$player->hasPermission(self::PERMISSION)){
                continue;
            }
            if($toast){
                if($player !== $sender){
                    $this->plugin->sendToast(
                        $player,
                        "addons.$noticeKey.notice.toast.title",
                        "addons.$noticeKey.notice.toast.body",
                        [],
                        self::ICON_NOTICE
                    );
                }
                continue;
            }
            $player->sendTitle(
                $this->translate($player, "addons.$noticeKey.notice.title"),
                $this->translate($player, "addons.$noticeKey.notice.subtitle"),
                10,
                80,
                20
            );
            $player->sendActionBarMessage($this->translate($player, "addons.$noticeKey.notice.actionbar"));
        }
    }

    /** `/addons manage`: a player turns the add-ons of the addons folder on or off with one form */
    private function manage(CommandSender $sender) : bool{
        if(!$sender instanceof Player){
            $sender->sendMessage($this->translate($sender, "addons.manage.onlyPlayer"));
            return true;
        }

        $folderAddons = $this->addonsManager->getFolderAddons();
        if(count($folderAddons) === 0){
            $sender->sendMessage($this->translate($sender, "addons.list.empty", [$this->addonsManager->getFolderPath()]));
            FeedbackSounds::error()->send($sender);
            return true;
        }

        $options = [];
        $checked = [];
        foreach($folderAddons as $addons){
            $options[] = $this->translate($sender, "addons.form.manage.option", [
                $addons->getName(),
                $addons->getVersion(),
                $this->typeName($sender, $addons)
            ]);
            $checked[] = !$this->addonsManager->isDisabled($addons);
        }
        $sender->sendForm(new ToggleAddonsForm(
            $this->translate($sender, "addons.form.manage.title"),
            $this->translate($sender, "addons.form.manage.content"),
            $this->translate($sender, "addons.form.manage.label"),
            $options,
            $checked,
            function(Player $player, array $nowChecked) use ($folderAddons) : void{
                $this->applyToggles($player, $folderAddons, $nowChecked);
            }
        ));
        FeedbackSounds::open()->send($sender);
        return true;
    }

    /**
     * @param Addons[]  $folderAddons the add-ons of the form, in the order of its options
     * @param list<bool> $nowChecked  whether each of them is checked
     */
    private function applyToggles(Player $player, array $folderAddons, array $nowChecked) : void{
        $enabled = [];
        foreach($folderAddons as $index => $addons){
            $enabled[strtolower($addons->getUuid())] = $nowChecked[$index] ?? !$this->addonsManager->isDisabled($addons);
        }

        try{
            $result = $this->addonsManager->setFolderAddonsEnabled($enabled);
        }catch(\RuntimeException $e){
            $this->plugin->getLogger()->warning("Could not save which add-ons are off: " . $e->getMessage());
            $player->sendMessage($this->translate($player, "addons.manage.saveFailed", [$e->getMessage()]));
            FeedbackSounds::error()->send($player);
            return;
        }

        foreach($result["failed"] as $name => $reason){
            $player->sendMessage($this->translate($player, "addons.manage.failed", [$name, $reason]));
        }
        $enabledCount = count($result["enabled"]);
        $disabledCount = count($result["disabled"]);
        if($enabledCount === 0 && $disabledCount === 0){
            $player->sendMessage($this->translate($player, "addons.manage.unchanged"));
            (count($result["failed"]) > 0 ? FeedbackSounds::error() : FeedbackSounds::close())->send($player);
            return;
        }

        if($this->plugin->isToastEnabled()){
            $this->plugin->sendToast(
                $player,
                "addons.manage.toast.title",
                "addons.manage.toast.body",
                [$enabledCount, $disabledCount],
                self::ICON_MANAGE
            );
        }else{
            $player->sendMessage($this->translate($player, "addons.manage.success", [$enabledCount, $disabledCount]));
        }
        (match(true){
            $disabledCount === 0 => FeedbackSounds::toggleOn(),
            $enabledCount === 0 => FeedbackSounds::toggleOff(),
            default => FeedbackSounds::success()
        })->send($player);
        $this->notifyRejoin($player, "manage");
    }

    private function typeName(CommandSender $sender, Addons $addons) : string{
        $id = $addons->getType() === ResourcePackType::BEHAVIORS ? "addons.type.behavior" : "addons.type.resource";
        return $this->translate($sender, $addons->hasScripts() ? "$id.scripts" : $id);
    }

    private function sourceName(CommandSender $sender, Addons $addons) : string{
        return $this->translate($sender, $this->addonsManager->isFromFolder($addons) ? "addons.source.folder" : "addons.source.plugin");
    }
}
