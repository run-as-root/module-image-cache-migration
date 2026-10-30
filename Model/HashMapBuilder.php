<?php

declare(strict_types=1);

namespace RunAsRoot\ImageCacheMigration\Model;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product\Image\ConvertImageMiscParamsToReadableFormat;
use Magento\Catalog\Model\Product\Image\ParamsBuilder;
use Magento\Framework\App\Area;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\View\ConfigInterface;
use Magento\Framework\View\Design\Theme\FlyweightFactory;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Builds the map of the catalog image cache directory names: the hash used before Magento 2.4.9 => the current hash
 *
 * The old hash is an HMAC (md5) of the image parameters with the encryption key, the new one is a plain md5
 * of the same parameters. The old name can't be converted into the new one, so both are calculated from
 * the image parameters of the view.xml files.
 */
class HashMapBuilder
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly DesignInterface $design,
        private readonly FlyweightFactory $themeFactory,
        private readonly ConfigInterface $viewConfig,
        private readonly ParamsBuilder $paramsBuilder,
        private readonly ConvertImageMiscParamsToReadableFormat $miscParamsConverter,
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    /**
     * @return array<string, string> old hash => new hash
     */
    public function build(): array
    {
        $keys = $this->getEncryptionKeys();
        $map = [];

        foreach ($this->getImageParameterStrings() as $parameters) {
            $newHash = hash('md5', $parameters);

            foreach ($keys as $key) {
                $oldHash = hash_hmac('md5', $parameters, $key);

                if ($oldHash !== $newHash) {
                    $map[$oldHash] = $newHash;
                }
            }
        }

        return $map;
    }

    /**
     * @return string[] unique strings the cache directory hashes are calculated from
     */
    private function getImageParameterStrings(): array
    {
        $strings = [];

        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();
            $themeId = $this->design->getConfigurationDesignTheme(Area::AREA_FRONTEND, ['store' => $storeId]);

            $viewConfig = $this->viewConfig->getViewConfig([
                'area' => Area::AREA_FRONTEND,
                'themeModel' => $this->themeFactory->create($themeId),
            ]);

            $images = $viewConfig->getMediaEntities('Magento_Catalog', ImageHelper::MEDIA_TYPE_CONFIG_NODE);

            foreach ($images as $imageArguments) {
                $miscParams = $this->paramsBuilder->build($imageArguments, $storeId);
                // The image type is not a part of the hash, see Magento\Catalog\Model\View\Asset\Image
                unset($miscParams['image_type']);
                $readable = $this->miscParamsConverter->convertImageMiscParamsToReadableFormat($miscParams);
                $strings[implode('_', $readable)] = true;
            }
        }

        return array_keys($strings);
    }

    /**
     * @return string[]
     */
    private function getEncryptionKeys(): array
    {
        $cryptKey = trim((string) $this->deploymentConfig->get(Encryptor::PARAM_CRYPT_KEY));

        // After the key rotation the setting holds several keys separated by whitespace, see Encryptor
        return $cryptKey === '' ? [] : preg_split('/\s+/', $cryptKey);
    }
}
