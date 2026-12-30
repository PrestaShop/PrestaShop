<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\DataTransformer;

use JsonException;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * Transforms a list into a JSON string and back
 */
final class JsonListDataTransformer implements DataTransformerInterface
{
    public function transform(mixed $value): string
    {
        return json_encode($value ?? [], JSON_THROW_ON_ERROR);
    }

    public function reverseTransform(mixed $value): array
    {
        if (null === $value || '' === $value) {
            return [];
        }

        try {
            $list = json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new TransformationFailedException('Invalid JSON', 0, $e);
        }

        if (!is_array($list) || !array_is_list($list)) {
            throw new TransformationFailedException('A JSON list is expected');
        }

        return $list;
    }
}
