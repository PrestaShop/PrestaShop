<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Presenter\Product;

trait ProductImagesTrait
{
    /**
     * Select the images, default image and listing cover for a product or combination.
     */
    protected function getProductImageFields(array $productImages, int $combinationId, bool $useCombinationImage, $cover = null): array
    {
        // Get filtered product images matching the specified id_product_attribute
        $images = $this->filterImagesForCombination($productImages, $combinationId);

        /*
         * Get default image for the current product/combination.
         * This image is usually used on places where we 100% need to show the image of the combination (cart, order confirmation).
         * It's always the first image associated to that product/combination.
         */
        $defaultImage = reset($images);

        /*
         * Now let's define product's cover - the image used in listings.
         *
         * For products without combinations, it's simple. It's always the cover.
         *
         * For products with combinations, we can configure it. Two options:
         * 1) Always use the cover, even if it's not assigned to the combination (for example some general image with color palette).
         * 2) Use first image assigned to the combination passed to the presenter.
         * This setting is controlled by PS_USE_COMBINATION_IMAGE_IN_LISTING property.
         */
        if (!$combinationId || !$useCombinationImage) {
            foreach ($productImages as $image) {
                if (isset($image['cover'])) {
                    $cover = $image;

                    break;
                }
            }
        }

        // In other cases or if cover was not found, we use the first image
        return ['images' => $images, 'default_image' => $defaultImage, 'cover' => $cover ?? $defaultImage];
    }

    /**
     * @param array $images
     * @param int $productAttributeId
     *
     * @return array
     */
    protected function filterImagesForCombination(
        array $images,
        int $productAttributeId,
    ) {
        // Select images assigned to the requested combination.
        $filteredImages = [];
        foreach ($images as $image) {
            if (in_array($productAttributeId, $image['associatedVariants'])) {
                $filteredImages[] = $image;
            }
        }

        return 0 === count($filteredImages) ? $images : $filteredImages;
    }
}
