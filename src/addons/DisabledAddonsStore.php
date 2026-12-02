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

namespace ref\api\addonsmanager\addons;

/**
 * The UUIDs of the add-ons of the addons folder that are turned off, kept in a JSON file so that they stay off after a
 * restart or a reload.
 */
final class DisabledAddonsStore{

    /** @var array<string, true> lowercase UUID => true */
    private array $ids = [];

    public function __construct(private readonly string $path){
        $contents = is_file($path) ? file_get_contents($path) : false;
        if($contents === false){
            return;
        }
        $decoded = json_decode($contents, true);
        if(!is_array($decoded)){
            return;
        }
        foreach($decoded as $id){
            if(is_string($id) && $id !== ""){
                $this->ids[strtolower($id)] = true;
            }
        }
    }

    public function isDisabled(string $uuid) : bool{
        return isset($this->ids[strtolower($uuid)]);
    }

    public function setDisabled(string $uuid, bool $disabled) : void{
        if($disabled){
            $this->ids[strtolower($uuid)] = true;
        }else{
            unset($this->ids[strtolower($uuid)]);
        }
    }

    /**
     * Writes the file, or deletes it (and the folder if it is empty) when nothing is turned off.
     *
     * @throws \RuntimeException if the file cannot be written
     */
    public function save() : void{
        if(count($this->ids) === 0){
            if(is_file($this->path) && !@unlink($this->path)){
                throw new \RuntimeException("Could not delete {$this->path}");
            }
            @rmdir(dirname($this->path)); // only an empty folder is removed
            return;
        }

        $directory = dirname($this->path);
        if(!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)){
            throw new \RuntimeException("Could not create $directory");
        }
        $json = json_encode(array_keys($this->ids), JSON_PRETTY_PRINT);
        $temporary = $this->path . ".tmp";
        if($json === false || file_put_contents($temporary, $json . "\n") === false || !@rename($temporary, $this->path)){
            throw new \RuntimeException("Could not write {$this->path}");
        }
    }
}
