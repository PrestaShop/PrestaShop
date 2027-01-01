<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Title\Repository;

use Gender;
use PrestaShop\PrestaShop\Adapter\Title\Validate\TitleValidator;
use PrestaShop\PrestaShop\Core\Domain\Title\Exception\CannotAddTitleException;
use PrestaShop\PrestaShop\Core\Domain\Title\Exception\CannotDeleteTitleException;
use PrestaShop\PrestaShop\Core\Domain\Title\Exception\CannotUpdateTitleException;
use PrestaShop\PrestaShop\Core\Domain\Title\Exception\TitleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Title\ValueObject\TitleId;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Repository\AbstractObjectModelRepository;

/**
 * Provides access to Title data source
 */
class TitleRepository extends AbstractObjectModelRepository
{
    /**
     * @var TitleValidator
     */
    private $titleValidator;

    public function __construct(
        TitleValidator $titleValidator
    ) {
        $this->titleValidator = $titleValidator;
    }

    /**
     * @throws CoreException
     * @throws TitleNotFoundException
     */
    public function get(TitleId $titleId): Gender
    {
        /** @var Gender $title */
        $title = $this->getObjectModel(
            $titleId->getValue(),
            Gender::class,
            TitleNotFoundException::class
        );

        return $title;
    }

    public function add(Gender $title, int $errorCode = 0): TitleId
    {
        $this->titleValidator->validate($title);
        $id = $this->addObjectModel(
            $title,
            CannotAddTitleException::class,
            $errorCode
        );

        return new TitleId($id);
    }

    public function partialUpdate(
        Gender $title,
        array $propertiesToUpdate,
        int $errorCode
    ): void {
        $this->partiallyUpdateObjectModel(
            $title,
            $propertiesToUpdate,
            CannotUpdateTitleException::class,
            $errorCode
        );
    }

    /**
     * @throws CoreException
     * @throws TitleNotFoundException
     */
    public function delete(Gender $title): void
    {
        $this->deleteObjectModel(
            $title,
            CannotDeleteTitleException::class
        );
    }
}
