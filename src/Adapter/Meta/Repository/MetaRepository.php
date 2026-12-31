<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Meta\Repository;

use Meta;
use PrestaShop\PrestaShop\Core\Domain\Meta\Exception\CannotEditMetaException;
use PrestaShop\PrestaShop\Core\Domain\Meta\Exception\MetaNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Meta\ValueObject\MetaId;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Repository\AbstractObjectModelRepository;

class MetaRepository extends AbstractObjectModelRepository
{
    /**
     * @throws MetaNotFoundException
     * @throws CoreException
     */
    public function get(MetaId $metaId): Meta
    {
        /** @var Meta $meta */
        $meta = $this->getObjectModel(
            $metaId->getValue(),
            Meta::class,
            MetaNotFoundException::class
        );

        return $meta;
    }

    /**
     * @param array<int|string, string|int[]> $propertiesToUpdate
     *
     * @throws CannotEditMetaException
     * @throws CoreException
     */
    public function partialUpdate(Meta $meta, array $propertiesToUpdate): void
    {
        $this->partiallyUpdateObjectModel(
            $meta,
            $propertiesToUpdate,
            CannotEditMetaException::class
        );
    }
}
