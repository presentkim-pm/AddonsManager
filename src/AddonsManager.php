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

use InvalidArgumentException;
use kim\present\register\resourcepack\BehaviorPackRegister;
use kim\present\register\resourcepack\ResourcePackRegister;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use pocketmine\plugin\Plugin;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\Server;
use pocketmine\utils\SingletonTrait;
use ref\api\addonsmanager\addons\Addons;
use ref\api\addonsmanager\addons\DisabledAddonsStore;
use ref\api\addonsmanager\addons\FolderAddons;
use ref\api\addonsmanager\addons\ZippedAddons;

use function array_diff;
use function array_merge;
use function array_values;
use function count;
use function file_exists;
use function is_dir;
use function mkdir;
use function preg_match;
use function scandir;
use function strtolower;

final class AddonsManager{
    use SingletonTrait;

    /** @var array<string, Addons> */
    private array $resourcePacks = [];
    /** @var array<string, Addons> */
    private array $behaviorPacks = [];

    /**
     * The enabled plugin that sends the add-ons, null while it is not enabled.
     * Add-ons registered before (from onLoad() of other plugins) are kept and sent once it is enabled.
     */
    private ?Plugin $owner = null;

    /** @var array<string, Addons> add-ons loaded from the server's addons folder, by lowercase UUID */
    private array $folderAddons = [];

    /** @var array<string, Addons> add-ons of the addons folder that are turned off (not sent), by lowercase UUID */
    private array $disabledAddons = [];

    private ?DisabledAddonsStore $disabledStore = null;

    /** @var array<string, string> reason by the file or folder name that failed to load in the last load of the folder */
    private array $loadErrors = [];

    public function __construct(){
        $logger = Server::getInstance()->getLogger();
        $logger->info("Loading addons...");
        $failed = $this->loadFolder();
        $logger->debug("Successfully loaded " . count($this->folderAddons) . " addons" . (count($failed) > 0 ? ", " . count($failed) . " failed" : ""));
    }

    /** Returns the path of the server's addons folder */
    public function getFolderPath() : string{
        return Server::getInstance()->getDataPath() . "addons/";
    }

    /**
     * Loads the server's addons folder again, replacing the add-ons previously loaded from it.
     * Add-ons registered by plugins are kept. Players that are already connected need to rejoin to receive the changes.
     *
     * @return string[] names of the files or folders that failed to load
     */
    public function reload() : array{
        foreach($this->folderAddons as $id => $addons){
            if($this->get($id) === $addons){
                $this->unregister($id);
            }
        }
        $this->folderAddons = [];
        $this->disabledAddons = [];
        return $this->loadFolder();
    }

    private function getDisabledStore() : DisabledAddonsStore{
        return $this->disabledStore ??= new DisabledAddonsStore(
            Server::getInstance()->getDataPath() . "plugin_data/AddonsManager/disabled.json"
        );
    }

    /**
     * Returns the add-ons of the server's addons folder, the ones that are turned off too.
     *
     * @return Addons[]
     */
    public function getFolderAddons() : array{
        return array_values($this->folderAddons);
    }

    /** Returns whether the add-on of the addons folder is turned off, so it is not sent to the players. */
    public function isDisabled(Addons $addons) : bool{
        return ($this->disabledAddons[strtolower($addons->getUuid())] ?? null) === $addons;
    }

    /**
     * Turns the add-ons of the addons folder on or off, and remembers it for the next start and reload.
     * An off add-on stays loaded but is not sent to the players that join from now on.
     * The add-ons that are not in the addons folder are not changed.
     *
     * @param array<string, bool> $enabled lowercase UUID => whether it should be on
     *
     * @return array{enabled: Addons[], disabled: Addons[], failed: array<string, string>} what changed, and the reason
     *     (by the name) of the add-ons that could not be turned on
     * @throws \RuntimeException if the state could not be saved (the add-ons are changed until the next reload)
     */
    public function setFolderAddonsEnabled(array $enabled) : array{
        $result = ["enabled" => [], "disabled" => [], "failed" => []];
        $store = $this->getDisabledStore();
        foreach($enabled as $id => $on){
            $id = strtolower($id);
            $addons = $this->folderAddons[$id] ?? null;
            if($addons === null){
                continue;
            }
            if($on && isset($this->disabledAddons[$id])){
                try{
                    $this->register($addons);
                }catch(InvalidArgumentException $e){
                    $result["failed"][$addons->getName()] = $e->getMessage();
                    continue;
                }
                unset($this->disabledAddons[$id]);
                $store->setDisabled($id, false);
                $result["enabled"][] = $addons;
            }elseif(!$on && !isset($this->disabledAddons[$id])){
                $this->unregister($id);
                $this->disabledAddons[$id] = $addons;
                $store->setDisabled($id, true);
                $result["disabled"][] = $addons;
            }
        }
        $store->save();
        return $result;
    }

    /**
     * Returns why the files or folders of the server's addons folder failed to load in the last load.
     *
     * @return array<string, string> reason by the file or folder name
     */
    public function getLoadErrors() : array{
        return $this->loadErrors;
    }

    /** Returns whether the add-on was loaded from the server's addons folder */
    public function isFromFolder(Addons $addons) : bool{
        return ($this->folderAddons[strtolower($addons->getUuid())] ?? null) === $addons;
    }

    /** @return string[] names of the files or folders that failed to load */
    private function loadFolder() : array{
        $logger = Server::getInstance()->getLogger();
        $addonsPath = $this->getFolderPath();
        if(!file_exists($addonsPath)){
            mkdir($addonsPath, 0777, true);
        }

        $failed = [];
        $this->loadErrors = [];
        foreach(array_diff(scandir($addonsPath) ?: [], [".", ".."]) as $innerPath){
            $realPath = $addonsPath . $innerPath;
            try{
                if(is_dir($realPath)){
                    if(!file_exists("$realPath/" . Addons::MANIFEST_FILE)){
                        continue;
                    }
                    $addons = new FolderAddons($realPath);
                }elseif(preg_match("/^(.+)\.(zip|mcpack)$/i", $realPath)){
                    $addons = new ZippedAddons($realPath);
                }else{
                    continue;
                }
                $id = strtolower($addons->getUuid());
                if($this->getDisabledStore()->isDisabled($id)){
                    $this->disabledAddons[$id] = $addons; // loaded, but not sent
                }else{
                    $this->register($addons);
                }
                $this->folderAddons[$id] = $addons;
            }catch(ResourcePackException|InvalidArgumentException $e){
                $logger->warning("Failed to load addons $innerPath: " . $e->getMessage());
                $failed[] = $innerPath;
                $this->loadErrors[$innerPath] = $e->getMessage();
            }
        }
        return $failed;
    }

    /**
     * Registers the add-on for the players that join from now on, replacing an add-on with the same UUID.
     * Resource packs are added to the server's resource pack stack, behavior packs are sent with resourcepack-register.
     *
     * @return $this
     * @throws InvalidArgumentException if the add-on has an invalid type, or the server has a resource pack with the same UUID
     */
    public function register(Addons $addons) : self{
        $type = $addons->getType();
        if($type !== ResourcePackType::RESOURCES && $type !== ResourcePackType::BEHAVIORS){
            throw new InvalidArgumentException("Invalid Addons type");
        }
        $id = $addons->getPackId();
        $this->unregister($id);
        if($this->owner !== null){
            $this->publish($this->owner, $addons);
        }
        if($type === ResourcePackType::RESOURCES){
            $this->resourcePacks[$id] = $addons;
        }else{
            $this->behaviorPacks[$id] = $addons;
        }
        return $this;
    }

    /** Remove the resource pack or behavior pack matching the specified UUID string. */
    public function unregister(string $id) : self{
        $id = strtolower($id);
        if($this->owner !== null){
            if(isset($this->resourcePacks[$id])){
                ResourcePackRegister::unregisterPack($id);
            }
            if(isset($this->behaviorPacks[$id])){
                BehaviorPackRegister::unregister($this->owner, $id);
            }
        }
        unset($this->resourcePacks[$id], $this->behaviorPacks[$id]);
        return $this;
    }

    /**
     * Starts sending the add-ons, as the given (enabled) plugin. Add-ons that cannot be sent are logged and removed.
     *
     * @internal Called by the plugin when it is enabled
     */
    public function attach(Plugin $owner) : void{
        $this->owner = $owner;
        foreach($this->getAllAddons() as $addons){
            try{
                $this->publish($owner, $addons);
            }catch(InvalidArgumentException $e){
                $owner->getLogger()->warning("Failed to register addons {$addons->getName()}: " . $e->getMessage());
                unset($this->resourcePacks[$addons->getPackId()], $this->behaviorPacks[$addons->getPackId()]);
            }
        }
    }

    /**
     * Stops sending the add-ons. They stay registered and are sent again by the next attach().
     *
     * @internal Called by the plugin when it is disabled
     */
    public function detach() : void{
        if($this->owner === null){
            return;
        }
        foreach($this->resourcePacks as $id => $_){
            ResourcePackRegister::unregisterPack($id);
        }
        foreach($this->behaviorPacks as $id => $_){
            BehaviorPackRegister::unregister($this->owner, $id);
        }
        $this->owner = null;
    }

    /** @throws InvalidArgumentException */
    private function publish(Plugin $owner, Addons $addons) : void{
        if($addons->getType() === ResourcePackType::RESOURCES){
            ResourcePackRegister::registerPack($addons);
        }else{
            BehaviorPackRegister::register($owner, $addons, $addons->hasScripts());
        }
    }

    /** Returns the resource pack or behavior pack matching the specified UUID string, or null if the ID was not recognized. */
    public function get(string $id) : ?Addons{
        $id = strtolower($id);
        return $this->resourcePacks[$id] ?? $this->behaviorPacks[$id] ?? null;
    }

    /** @return Addons[] */
    public function getAllAddons() : array{
        return array_values(array_merge($this->resourcePacks, $this->behaviorPacks));
    }

    /** @return Addons[] */
    public function getResourcePacks() : array{
        return $this->resourcePacks;
    }

    /** @return Addons[] */
    public function getBehaviorPacks() : array{
        return $this->behaviorPacks;
    }
}