<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\OrderState\Command;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\OrderState\Command\AddOrderStateCommand;
use ReflectionMethod;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;

class AddOrderStateCommandTest extends TestCase
{
    /**
     * The Admin API documents the request body from the properties exposed by the command accessors, so a constructor
     * parameter without a matching accessor is missing from the documentation.
     */
    public function testEveryConstructorParameterIsExposedAsAProperty(): void
    {
        $properties = (new ReflectionExtractor())->getProperties(AddOrderStateCommand::class);

        foreach ((new ReflectionMethod(AddOrderStateCommand::class, '__construct'))->getParameters() as $parameter) {
            $this->assertContains($parameter->getName(), $properties);
        }
    }

    public function testIsSendEmail(): void
    {
        $this->assertTrue($this->createCommand(true)->isSendEmail());
        $this->assertFalse($this->createCommand(false)->isSendEmail());
    }

    private function createCommand(bool $sendEmail): AddOrderStateCommand
    {
        return new AddOrderStateCommand(['1' => 'Awaiting pickup'], '#4169E1', false, false, false, $sendEmail, false, false, false, false, false, []);
    }
}
