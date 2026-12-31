<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Language\CommandHandler;

use Language;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Image\ImageValidator;
use PrestaShop\PrestaShop\Adapter\Language\CommandHandler\EditLanguageHandler;
use PrestaShop\PrestaShop\Core\Domain\Language\Command\EditLanguageCommand;
use ReflectionMethod;

class EditLanguageHandlerTest extends TestCase
{
    public function testTranslationsAreMovedToTheNewIsoCode(): void
    {
        $language = $this->createMock(Language::class);
        $language->iso_code = 'gb';
        $language->expects($this->once())->method('moveToIso')->with('ie');

        $this->moveTranslations($language, (new EditLanguageCommand(2))->setIsoCode('ie'));
    }

    public function testTranslationsAreNotMovedWhenTheIsoCodeIsTheSame(): void
    {
        $language = $this->createMock(Language::class);
        $language->iso_code = 'gb';
        $language->expects($this->never())->method('moveToIso');

        $this->moveTranslations($language, (new EditLanguageCommand(2))->setIsoCode('gb'));
        $this->moveTranslations($language, new EditLanguageCommand(2));
    }

    private function moveTranslations(Language $language, EditLanguageCommand $command): void
    {
        $handler = new EditLanguageHandler($this->createMock(ImageValidator::class));
        $method = new ReflectionMethod(EditLanguageHandler::class, 'moveTranslationsIfIsoChanged');
        $method->invoke($handler, $language, $command);
    }
}
