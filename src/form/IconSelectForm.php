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

namespace ref\api\addonsmanager\form;

use pocketmine\form\Form;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;

/**
 * A form with a list of buttons that have an icon, each with its own handler.
 *
 * The title starts with {@link TITLE_MARKER}, which the resource pack of the plugin (resources/pack) draws as an icon
 * grid. Every character of the marker is a formatting code, so the title looks normal without the pack, and the icon
 * paths of the buttons are the textures of the pack.
 */
final class IconSelectForm implements Form{

    /** Must be the same as the marker of resources/pack/ui (a test checks it) */
    public const TITLE_MARKER = "§a§d§d§o§n§s§g§r§i§d§r";

    public const ICON_RESOURCE = "textures/addonsmanager/pack_resource";
    public const ICON_BEHAVIOR = "textures/addonsmanager/pack_behavior";
    public const ICON_SCRIPT = "textures/addonsmanager/pack_script";
    public const ICON_ERROR = "textures/addonsmanager/pack_error";

    /** @var list<array{text: string, image?: array{type: string, data: string}}> */
    private array $buttons = [];

    /** @var list<\Closure(Player) : void> */
    private array $handlers = [];

    /** @param (\Closure(Player) : void)|null $onClose Called when the player closes the form */
    public function __construct(
        private readonly string $title,
        private readonly string $content,
        private readonly ?\Closure $onClose = null
    ){}

    /**
     * @param string                $icon    A texture path of the resource pack, "" for no icon
     * @param \Closure(Player) : void $handler
     *
     * @return $this
     */
    public function addButton(string $text, string $icon, \Closure $handler) : self{
        $button = ["text" => $text];
        if($icon !== ""){
            $button["image"] = ["type" => "path", "data" => $icon];
        }
        $this->buttons[] = $button;
        $this->handlers[] = $handler;
        return $this;
    }

    public function jsonSerialize() : array{
        return [
            "type" => "form",
            "title" => self::TITLE_MARKER . $this->title,
            "content" => $this->content,
            "buttons" => $this->buttons
        ];
    }

    public function handleResponse(Player $player, mixed $data) : void{
        if($data === null){
            if($this->onClose !== null){
                ($this->onClose)($player);
            }
            return;
        }
        if(!is_int($data) || $data < 0 || $data >= count($this->handlers)){
            throw new FormValidationException("Expected a button index between 0 and " . (count($this->handlers) - 1) . ", got " . get_debug_type($data));
        }
        ($this->handlers[$data])($player);
    }
}
