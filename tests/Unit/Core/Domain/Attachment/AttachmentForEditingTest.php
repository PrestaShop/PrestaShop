<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Attachment;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Command\EditAttachmentCommand;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Query\GetAttachmentForEditing;
use PrestaShop\PrestaShop\Core\Domain\Attachment\ValueObject\AttachmentId;

class AttachmentForEditingTest extends TestCase
{
    public function testGetAttachmentForEditingAcceptsAScalarId(): void
    {
        $query = new GetAttachmentForEditing(42);

        $this->assertSame(42, $query->getAttachmentId()->getValue());
    }

    public function testEditAttachmentCommandAcceptsAScalarId(): void
    {
        $command = new EditAttachmentCommand(42);

        $this->assertSame(42, $command->getAttachmentId()->getValue());
    }

    public function testEditAttachmentCommandStillAcceptsAnAttachmentId(): void
    {
        $command = new EditAttachmentCommand(new AttachmentId(42));

        $this->assertSame(42, $command->getAttachmentId()->getValue());
    }
}
