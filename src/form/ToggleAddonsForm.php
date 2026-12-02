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
 * A form to turn several add-ons on or off at once: one `multiselect` row (a list of checkboxes) of the custom form.
 *
 * `multiselect` is not in PocketMine's form classes, so the JSON is written here. It is drawn by the Bedrock client
 * 1.26.50 and later. The client answers a row with the numbers of the checked options, or with `null` when none is
 * checked (not an empty array).
 */
final class ToggleAddonsForm implements Form{

    /**
     * @param string                              $title
     * @param string                              $content Text above the checkboxes
     * @param string                              $label   Text of the multiselect row
     * @param list<string>                        $options The text of each checkbox
     * @param list<bool>                          $checked Whether each checkbox is checked when the form opens
     * @param \Closure(Player, list<bool>) : void $onSubmit Called with whether each option is checked
     */
    public function __construct(
        private readonly string $title,
        private readonly string $content,
        private readonly string $label,
        private readonly array $options,
        private readonly array $checked,
        private readonly \Closure $onSubmit
    ){}

    public function jsonSerialize() : array{
        $default = [];
        foreach($this->checked as $index => $checked){
            if($checked){
                $default[] = $index;
            }
        }
        return [
            "type" => "custom_form",
            "title" => $this->title,
            "content" => [
                ["type" => "label", "text" => $this->content],
                ["type" => "multiselect", "text" => $this->label, "options" => $this->options, "default" => $default]
            ]
        ];
    }

    public function handleResponse(Player $player, mixed $data) : void{
        if($data === null){
            return; // closed
        }
        if(!is_array($data) || count($data) !== 2){
            throw new FormValidationException("Expected an array of 2 rows, got " . get_debug_type($data));
        }
        $selected = $data[1];
        if($selected !== null && !is_array($selected)){
            throw new FormValidationException("Expected null or an array of option numbers, got " . get_debug_type($selected));
        }

        $checked = array_fill(0, count($this->options), false);
        foreach($selected ?? [] as $index){
            if(!is_int($index) || !isset($checked[$index])){
                throw new FormValidationException("Option number out of range: " . json_encode($index));
            }
            $checked[$index] = true;
        }
        ($this->onSubmit)($player, $checked);
    }
}
