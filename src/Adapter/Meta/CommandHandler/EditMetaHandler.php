<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Meta\CommandHandler;

use Meta;
use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Adapter\Meta\MetaDataProvider;
use PrestaShop\PrestaShop\Adapter\Meta\Repository\MetaRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\DefaultLanguage;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\IsUrlRewrite;
use PrestaShop\PrestaShop\Core\Domain\Meta\Command\EditMetaCommand;
use PrestaShop\PrestaShop\Core\Domain\Meta\CommandHandler\EditMetaHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Meta\Exception\MetaConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Meta\Exception\MetaException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Class EditMetaHandler is responsible for editing meta data.
 *
 * @internal
 */
#[AsCommandHandler]
final class EditMetaHandler implements EditMetaHandlerInterface
{
    use LocalizedObjectModelTrait;

    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly MetaDataProvider $metaDataProvider,
        private readonly MetaRepository $metaRepository,
    ) {
    }

    /**
     * {@inheritdoc}
     *
     * @throws MetaException
     */
    public function handle(EditMetaCommand $command)
    {
        $entity = $this->metaRepository->get($command->getMetaId());
        $propertiesToUpdate = [];

        if (null !== $command->getPageName()) {
            $this->assertIsValidPageName($entity->page, $command);
            $entity->page = $command->getPageName()->getValue();
            $propertiesToUpdate[] = 'page';
        }
        if (null !== $command->getLocalisedRewriteUrls()) {
            $this->fillLocalizedValues($entity, 'url_rewrite', $command->getLocalisedRewriteUrls(), $propertiesToUpdate);
        }
        if (null !== $command->getLocalisedPageTitles()) {
            $this->fillLocalizedValues($entity, 'title', $command->getLocalisedPageTitles(), $propertiesToUpdate);
        }
        if (null !== $command->getLocalisedMetaDescriptions()) {
            $this->fillLocalizedValues($entity, 'description', $command->getLocalisedMetaDescriptions(), $propertiesToUpdate);
        }

        $this->assertUrlRewriteHasDefaultLanguage($entity);
        $this->assertIsUrlRewriteValid($entity);

        $this->metaRepository->partialUpdate($entity, $propertiesToUpdate);
    }

    /**
     * @param Meta $entity
     *
     * @throws MetaConstraintException
     */
    private function assertUrlRewriteHasDefaultLanguage(Meta $entity)
    {
        $urlRewriteErrors = $this->validator->validate(
            $entity->url_rewrite,
            new DefaultLanguage()
        );

        if ('index' !== $entity->page && 0 !== count($urlRewriteErrors)) {
            throw new MetaConstraintException('The url rewrite is missing for the default language when editing meta record', MetaConstraintException::INVALID_URL_REWRITE);
        }
    }

    /**
     * @param Meta $entity
     *
     * @throws MetaConstraintException
     */
    private function assertIsUrlRewriteValid(Meta $entity)
    {
        foreach ($entity->url_rewrite as $idLang => $rewriteUrl) {
            $errors = $this->validator->validate($rewriteUrl, new IsUrlRewrite());

            if (0 !== count($errors)) {
                throw new MetaConstraintException(sprintf('Url rewrite %s for language with id %s is not valid', $rewriteUrl, $idLang), MetaConstraintException::INVALID_URL_REWRITE);
            }
        }
    }

    /**
     * @param string $alreadyExistingPage
     * @param EditMetaCommand $command
     *
     * @throws MetaConstraintException
     */
    private function assertIsValidPageName($alreadyExistingPage, EditMetaCommand $command)
    {
        if ($command->getPageName()->getValue() === $alreadyExistingPage) {
            return;
        }

        $availablePages = $this->metaDataProvider->getAvailablePages();

        if (!in_array($command->getPageName()->getValue(), $availablePages, true)) {
            throw new MetaConstraintException(sprintf('Given page name %s is not available. Available values are %s', $command->getPageName()->getValue(), var_export($availablePages, true)), MetaConstraintException::INVALID_PAGE_NAME);
        }
    }
}
