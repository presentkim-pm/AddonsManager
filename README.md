<!-- PROJECT BADGES -->
<div align="center">

![Version][version-badge]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <h3>AddonsManager</h3>
  <p align="center">
    A simple add-ons manager (resource pack and behavior pack at once) for axolotl-pm/PocketMine-MP.

[Report a bug][issues-url] · [Request a feature][issues-url]

  </p>
</div>


<!-- ABOUT THE PROJECT -->

### Overview

- **What it does**
  - Loads every add-on in the `addons/` folder of your server (a folder with a `manifest.json`, a `.zip` or a `.mcpack`)
    and sends it to the players that join: resource packs **and** behavior packs.
  - Turns on the experimental toggles that add-ons usually need (`scripting`, `gametest`, `data_driven_items`,
    `upcoming_creator_features`, `experimental_molang_features`).
  - Exposes an API for other plugins to register their own add-ons.
- **Details**
  - `manifest.json` files may contain comments and trailing commas.
  - A missing pack UUID (all zeros) is generated from the contents of the pack.
  - An add-on that fails to load is logged and skipped instead of stopping the plugin.
  - Resource packs are added to the server's resource pack stack (after the packs of `resource_packs/`), so the server
    sends them like its own. Behavior packs and the experiments are sent with
    [presentkim/resourcepack-register](https://github.com/presentkim-pm/resourcepack-register), which lists them
    next to what other plugins added instead of replacing it. Everything is removed again when the plugin is disabled.
  - An add-on whose UUID is already used by a resource pack of the server is logged and skipped.

---

### Installation & Requirements

- **Server**
  - [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` or higher (`plugin.yml` `api: [5.51.0]`),
    which uses BedrockProtocol 64 (Bedrock `1.26.60`).
  - PHP `8.4` or higher with `ext-zip`.
- **Installation**
  - Download the `AddonsManager` phar from [GitHub Releases][releases-url] and place it into your server's `plugins` directory.
  - Put your add-ons into the `addons/` folder in the server's root directory (created on first start), then restart
    or run `/addons reload`.
- **Old versions**
  - The version for PocketMine-MP API 4 is kept on the
    [`legacy/pmmp-5.44`](https://github.com/presentkim-pm/addonsmanager/tree/legacy/pmmp-5.44) branch.
- **Development**
  - `composer install` then `composer test` runs the PHPUnit tests.

---

### Usage for plugins

```php
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackType;
use ref\api\addonsmanager\addons\FolderAddons;
use ref\api\addonsmanager\addons\PluginAddons;
use ref\api\addonsmanager\AddonsManager;
use ref\api\addonsmanager\builder\SimpleAddonsBuilder;

$manager = AddonsManager::getInstance();

// A folder, or a pack inside your plugin's resources/
$manager->register(new FolderAddons("/path/to/pack"));
$manager->register(new PluginAddons($this, "pack"));

// Built by code
$manager->register(
    (new SimpleAddonsBuilder(ResourcePackType::RESOURCES, "My pack", "A pack made by code"))
        ->json("textures/item_texture.json", [...])
        ->build()
);
```

Register before the players join. Add `depend: [ AddonsManager ]` to your `plugin.yml`. Add-ons registered in
`onLoad()` are sent once AddonsManager is enabled. `register()` throws `InvalidArgumentException` when the server
already has a resource pack with the same UUID.

---

### Commands & Permissions

| Command          | Description                                                                                  | Permission                      |
|------------------|----------------------------------------------------------------------------------------------|---------------------------------|
| `/addons list`   | Lists the loaded add-ons. A player gets a form (select an add-on for its details), the console gets text | `addonsmanager.command.list`    |
| `/addons reload` | Loads the `addons/` folder again without restarting the server                               | `addonsmanager.command.reload`  |

- `addonsmanager.command` (operators by default) includes both. The command is autocompleted in the clients
  ([presentkim/libcommand](https://github.com/presentkim-pm/libcommand)); the short forms `l` and `r` work too.
- The form shows each add-on's name, version and source (the `addons/` folder or a plugin). Its details page shows the UUID,
  type (resource or behavior), version, size, source and dependencies, and a button lists the files that failed to load
  with the reason.
- `/addons reload` only replaces the add-ons loaded from the `addons/` folder; add-ons registered by plugins are kept.
  Players that are already connected need to rejoin to receive the changes, so every online player with
  `addonsmanager.command` gets a title and an action bar notice about it.
- Messages are translated per player (`resources/locale/eng.ini`, `kor.ini`, [presentkim/libmultilingual](https://github.com/presentkim-pm/libmultilingual)).

---

### License

Distributed under the **LGPL 3.0 License**. See [LICENSE][license-url] for more information.


<!-- MARKDOWN LINKS & IMAGES -->
[version-badge]: https://img.shields.io/github/v/release/presentkim-pm/addonsmanager?style=for-the-badge

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/addonsmanager.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/addonsmanager.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/addonsmanager/stargazers

[releases-url]: https://github.com/presentkim-pm/addonsmanager/releases

[issues-url]: https://github.com/presentkim-pm/addonsmanager/issues

[license-url]: https://github.com/presentkim-pm/addonsmanager/blob/main/LICENSE
