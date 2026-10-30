---
title: Run As Root Image Cache Migration
keywords: catalog, product, media, image cache, upgrade
module_name: RunAsRoot_ImageCacheMigration
---

# Image Cache Migration

## Overview

Since Magento 2.4.9 the hash in the URLs of the resized catalog images (`media/catalog/product/cache/<hash>/...`)
is a plain `md5` of the image parameters. Before it was an HMAC (`md5`) of the same parameters with the encryption key
(`crypt/key` of `app/etc/env.php`). After the upgrade all the images get new URLs, and the images generated earlier
have to be generated once again.

The module provides a command which renames the old cache directories to the new hashes and leaves symlinks with
the old names. The images are not generated again, and both the old and the new URLs keep working.

## Technical Specification

### Console command

```
bin/magento run-as-root:image-cache:migrate-hashes [--dry-run]
```

Run the command once after the deployment of the upgrade, on an environment with the same `crypt/key` as before
the upgrade. `--dry-run` only shows what would be changed. The command can be safely run several times.

The old hashes can't be converted into the new ones, so the command calculates both hashes for all the images
of the `view.xml` files of the themes of every store and processes the cache directories with these names:

- the old directory is renamed to the new hash and a **relative** symlink with the old name is created,
- if the directory with the new hash already exists (the images were generated after the deployment), it is deleted
  with all its content and replaced with the old directory, so no images are generated again,
- the old names that are already symlinks are skipped,
- the directories not matching any image of `view.xml` (images with the sizes set in the code) are left untouched,
  Magento generates them again on demand.

The symlinks have no effect on Magento: `Flush Catalog Images Cache` deletes the directories with the symlinks.
The web server has to follow the symlinks (`disable_symlinks` of nginx must not be enabled for the media directory).
The old symlinks can be deleted at any time, for example, when the old URLs are not requested anymore.

### Classes

#### `\RunAsRoot\ImageCacheMigration\Model\HashMapBuilder`

Builds the map of the old hashes to the new ones from the image parameters of `view.xml`.

#### `\RunAsRoot\ImageCacheMigration\Model\CacheDirectoryMigrator`

Renames the cache directories and creates the symlinks.
