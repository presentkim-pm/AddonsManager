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

use Ahc\Json\Comment as CommentedJsonDecoder;
use InvalidArgumentException;
use JsonMapper;
use JsonMapper_Exception as JsonMapperException;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use pocketmine\resourcepacks\ResourcePack;
use pocketmine\resourcepacks\ResourcePackException;
use Ramsey\Uuid\Uuid;
use ref\api\addonsmanager\addons\json\Manifest;
use RuntimeException;
use stdClass;
use ZipArchive;

use function array_keys;
use function count;
use function file_get_contents;
use function gettype;
use function hash;
use function implode;
use function is_array;
use function json_encode;
use function md5;
use function preg_match;
use function str_ends_with;
use function strlen;
use function strtolower;
use function substr;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * An add-on (resource pack or behavior pack) kept in memory as a zip.
 *
 * It is a {@link ResourcePack}, so the server and resourcepack-register can send it to the clients.
 */
class Addons implements ResourcePack{
    private const MEANINGLESS_UUID_REGEX = "/^[0\-]*$/";
    private const TYPE_MAP = [
        "resources" => ResourcePackType::RESOURCES,
        "data" => ResourcePackType::BEHAVIORS,
        "script" => ResourcePackType::BEHAVIORS
    ];

    public const MANIFEST_FILE = "manifest.json";

    protected Manifest $manifest;
    protected ResourcePackType $type = ResourcePackType::INVALID;
    protected bool $hasScripts = false;

    /** @var array<string, string> innerPath => fileContents */
    protected array $files = [];
    protected string $contents;
    protected string $sha256;

    /**
     * @param array<string, string> $files innerPath => fileContents
     *
     * @throws ResourcePackException
     */
    public function __construct(array $files){
        $manifestFile = $files[self::MANIFEST_FILE] ?? null;
        if($manifestFile === null){
            throw new ResourcePackException("manifest.json not found in the addons");
        }

        try{
            $this->manifest = self::parseManifestFile($manifestFile);
        }catch(JsonMapperException $e){
            throw new ResourcePackException("Invalid manifest.json contents: " . $e->getMessage(), 0, $e);
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'pm$');
        if($tempPath === false){
            throw new ResourcePackException("Failed to create a temporary file for the addons archive");
        }
        $fullContents = "";

        $archive = new ZipArchive();
        if(($openResult = $archive->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE)) !== true){
            throw new ResourcePackException("Encountered ZipArchive error code $openResult while trying to create the addons archive");
        }
        foreach($files as $innerPath => $contents){
            if(str_ends_with($innerPath, ".json")){
                try{
                    $contents = json_encode((new CommentedJsonDecoder())->decode($contents), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }catch(RuntimeException){
                }
            }
            $this->files[$innerPath] = $contents;
            $archive->addFromString($innerPath, $contents);
            $archive->setCompressionName($innerPath, ZipArchive::CM_DEFLATE);
            $archive->setMtimeName($innerPath, 0);

            $fullContents .= $contents;
        }

        if(preg_match(self::MEANINGLESS_UUID_REGEX, $this->manifest->header->uuid) === 1){
            $this->manifest->header->uuid = self::hashToUuid(md5($fullContents));
        }
        if(!Uuid::isValid($this->manifest->header->uuid)){
            throw new ResourcePackException("Invalid UUID in the addons header: " . $this->manifest->header->uuid);
        }
        if(!isset($this->manifest->modules) || !is_array($this->manifest->modules) || count($this->manifest->modules) === 0){
            throw new ResourcePackException("Addons must have at least one module. (addons uuid: {$this->manifest->header->uuid})");
        }
        foreach($this->manifest->modules as $key => $module){
            $type = self::TYPE_MAP[$module->type] ?? ResourcePackType::INVALID;
            if($type === ResourcePackType::INVALID){
                throw new ResourcePackException("Module type must be 'resources', 'data' or 'script', '$module->type' given. (module uuid: $module->uuid)");
            }
            if($module->type === "script"){
                $this->hasScripts = true;
            }
            if($this->type !== ResourcePackType::INVALID && $this->type !== $type){
                throw new ResourcePackException("Multiple types of modules cannot exist in one add-on. (module uuid: $module->uuid)");
            }
            $this->type = $type;
            if(preg_match(self::MEANINGLESS_UUID_REGEX, $module->uuid) === 1){
                $module->uuid = self::hashToUuid(md5($fullContents . $key));
            }
        }
        $manifestContents = json_encode($this->manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->files[self::MANIFEST_FILE] = $manifestContents;
        $archive->addFromString(self::MANIFEST_FILE, $manifestContents);
        $archive->setCompressionName(self::MANIFEST_FILE, ZipArchive::CM_DEFLATE);
        $archive->setMtimeName(self::MANIFEST_FILE, 0);
        $archive->close();

        $contents = file_get_contents($tempPath);
        unlink($tempPath);
        if($contents === false){
            throw new ResourcePackException("Failed to read the addons archive");
        }
        $this->contents = $contents;
        $this->sha256 = hash("sha256", $this->contents, true);
    }

    /**
     * Returns the type of the addons.
     *
     * @see ResourcePackType
     */
    public function getType() : ResourcePackType{
        return $this->type;
    }

    /** Returns whether the addons has a script module */
    public function hasScripts() : bool{
        return $this->hasScripts;
    }

    /** Returns the Manifest object of the addons. */
    public function getManifest() : Manifest{
        return clone $this->manifest;
    }

    /** Returns the human-readable name of the addons */
    public function getName() : string{
        return $this->manifest->header->name;
    }

    /** Returns the addons UUID as a human-readable string */
    public function getUuid() : string{
        return $this->manifest->header->uuid;
    }

    /** Returns the size of the addons on disk in bytes. */
    public function getSize() : int{
        return strlen($this->contents);
    }

    /** Returns a version number for the addons in the format major.minor.patch */
    public function getVersion() : string{
        return implode(".", $this->manifest->header->version);
    }

    /**
     * Returns the raw SHA256 sum of the compressed addons zip. This is used by clients to validate addons downloads.
     *
     * @return string byte-array length 32 bytes
     */
    public function getSha256() : string{
        return $this->sha256;
    }

    /**
     * Returns a chunk of the addons zip as a byte-array for sending to clients.
     *
     * @param int $start Offset to start reading the chunk from
     * @param int $length Maximum length of data to return.
     *
     * @return string byte-array
     * @throws InvalidArgumentException if the chunk does not exist
     */
    public function getChunk(int $start, int $length) : string{
        return substr($this->contents, $start, $length);
    }

    public function getPackName() : string{
        return $this->getName();
    }

    /** Returns the lowercase UUID, as the server expects it */
    public function getPackId() : string{
        return strtolower($this->getUuid());
    }

    public function getPackSize() : int{
        return $this->getSize();
    }

    public function getPackVersion() : string{
        return $this->getVersion();
    }

    /** @throws InvalidArgumentException if the chunk does not exist */
    public function getPackChunk(int $start, int $length) : string{
        if($start < 0 || $start >= strlen($this->contents)){
            throw new InvalidArgumentException("Requested an addons chunk with invalid start offset");
        }
        return $this->getChunk($start, $length);
    }

    /** @return string[] */
    public function getFileList() : array{
        return array_keys($this->files);
    }

    /** Returns the contents of the specified file. */
    public function getFile(string $innerPath) : ?string{
        return $this->files[$innerPath] ?? null;
    }

    /** Formats the 32 hex digits of a hash as the 8-4-4-4-12 UUID string */
    private static function hashToUuid(string $hexHash) : string{
        return substr($hexHash, 0, 8) . "-" . substr($hexHash, 8, 4) . "-" . substr($hexHash, 12, 4) . "-" . substr($hexHash, 16, 4) . "-" . substr($hexHash, 20, 12);
    }

    /**
     * @throws JsonMapperException
     */
    public static function parseManifestFile(string $manifestFile) : Manifest{
        $manifestJson = (new CommentedJsonDecoder())->decode($manifestFile);
        if(!($manifestJson instanceof stdClass)){
            throw new RuntimeException("manifest.json should contain a JSON object, not " . gettype($manifestJson));
        }

        $mapper = new JsonMapper();
        $mapper->bExceptionOnUndefinedProperty = true;
        $mapper->bExceptionOnMissingData = true;

        return $mapper->map($manifestJson, new Manifest());
    }
}