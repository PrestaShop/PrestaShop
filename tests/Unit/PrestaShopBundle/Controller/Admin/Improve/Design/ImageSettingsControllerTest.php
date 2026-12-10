<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Controller\Admin\Improve\Design;

use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Controller\Admin\Improve\Design\ImageSettingsController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

class ImageSettingsControllerTest extends TestCase
{
    public function testInvalidFormDoesNotRegenerateThumbnails(): void
    {
        $controller = $this->getMockBuilder(ImageSettingsController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['createForm', 'dispatchCommand', 'addFlashFormErrors', 'redirectToRoute'])
            ->getMock();
        $form = $this->createMock(FormInterface::class);
        $form->method('isSubmitted')->willReturn(true);
        $form->method('isValid')->willReturn(false);
        $controller->method('createForm')->willReturn($form);
        $controller->expects(self::never())->method('dispatchCommand');
        $controller->expects(self::once())->method('addFlashFormErrors')->with($form, true);
        $controller->method('redirectToRoute')->with('admin_image_settings_index')
            ->willReturn(new RedirectResponse('/images'));

        self::assertSame('/images', $controller->regenerateThumbnailsAction(new Request())->getTargetUrl());
    }
}
