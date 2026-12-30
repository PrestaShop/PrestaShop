<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\AddProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\DeleteProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\EditProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Query\GetProfileForEditing;
use PrestaShop\PrestaShop\Core\Domain\Profile\QueryResult\EditableProfile;
use PrestaShop\PrestaShop\Core\Image\Uploader\Exception\UploadedImageConstraintException;
use Profile;
use Tests\Resources\DummyFileUploader;

class ProfileFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * Deleting a profile keeps its avatar, which a later profile with the same ID would get.
     *
     * @BeforeScenario
     */
    public function removeAvatars(): void
    {
        array_map('unlink', glob(_PS_PROFILE_IMG_DIR_ . '[0-9]*.jpg'));
    }

    /**
     * @Given profile :productReference with default name :profileName exists
     *
     * @param string $profileReference
     * @param string $profileName
     */
    public function assertProfileExists(string $profileReference, string $profileName): void
    {
        $profiles = Profile::getProfiles($this->getDefaultLangId());
        $foundProfile = null;
        foreach ($profiles as $profile) {
            if ($profileName === $profile['name']) {
                $foundProfile = $profile;
                break;
            }
        }

        Assert::assertNotNull($foundProfile);
        $this->getSharedStorage()->set($profileReference, (int) $foundProfile['id_profile']);
    }

    /**
     * @When I add a profile :profileReference with following information:
     *
     * @param string $profileReference
     * @param TableNode $table
     */
    public function addProfile(string $profileReference, TableNode $table): void
    {
        $data = $this->localizeByRows($table);
        $command = new AddProfileCommand($data['name']);
        if (isset($data['avatar'])) {
            $command->setAvatarPath(DummyFileUploader::upload($data['avatar']));
        }

        try {
            $profileId = $this->getCommandBus()->handle($command);
        } catch (UploadedImageConstraintException $e) {
            $this->setLastException($e);

            return;
        }
        $this->getSharedStorage()->set($profileReference, $profileId->getValue());
    }

    /**
     * @When I edit a profile :profileReference with following information:
     *
     * @param string $profileReference
     * @param TableNode $table
     */
    public function editProfile(string $profileReference, TableNode $table): void
    {
        $data = $this->localizeByRows($table);
        $command = new EditProfileCommand($this->getSharedStorage()->get($profileReference), $data['name'] ?? null);
        if (isset($data['avatar'])) {
            $command->setAvatarPath(DummyFileUploader::upload($data['avatar']));
        }

        try {
            $this->getCommandBus()->handle($command);
        } catch (UploadedImageConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I delete profile :profileReference
     *
     * @param string $profileReference
     */
    public function deleteProfile(string $profileReference): void
    {
        $this->getCommandBus()->handle(new DeleteProfileCommand(
            $this->getSharedStorage()->get($profileReference)
        ));
    }

    /**
     * @Then profile :profileReference should have the following information:
     *
     * @param string $profileReference
     * @param TableNode $table
     */
    public function assertProfile(string $profileReference, TableNode $table): void
    {
        $profileId = $this->getSharedStorage()->get($profileReference);
        /** @var EditableProfile $editableProfile */
        $editableProfile = $this->getQueryBus()->handle(new GetProfileForEditing($profileId));

        $data = $this->localizeByRows($table);
        if (isset($data['names'])) {
            Assert::assertEquals($editableProfile->getLocalizedNames(), $data['names']);
        }
        if (isset($data['avatarUrl'])) {
            Assert::assertEquals($editableProfile->getAvatarUrl(), $data['avatarUrl']);
        }
    }

    /**
     * @Then profile :profileReference cannot be found
     *
     * @param string $profileReference
     */
    public function assertProfileNotFound(string $profileReference): void
    {
        $caughtException = null;
        try {
            $this->getQueryBus()->handle(new GetProfileForEditing($this->getSharedStorage()->get($profileReference)));
        } catch (ProfileException $e) {
            $caughtException = $e;
        }

        Assert::assertInstanceOf(ProfileNotFoundException::class, $caughtException);
    }

    /**
     * @Then /^profile "(.+)" should (have|not have) its own avatar$/
     */
    public function assertHasAvatar(string $profileReference, string $expected): void
    {
        $profileId = $this->getSharedStorage()->get($profileReference);
        /** @var EditableProfile $editableProfile */
        $editableProfile = $this->getQueryBus()->handle(new GetProfileForEditing($profileId));

        Assert::assertSame('have' === $expected, file_exists(_PS_PROFILE_IMG_DIR_ . $profileId . '.jpg'));
        Assert::assertSame('have' === $expected, !str_contains($editableProfile->getAvatarUrl(), 'default.jpg'));
    }

    /**
     * @Then I should get an error that the avatar is not a valid image
     */
    public function assertLastErrorIsInvalidAvatar(): void
    {
        $this->assertLastErrorIs(UploadedImageConstraintException::class, UploadedImageConstraintException::UNRECOGNIZED_FORMAT);
    }

    /**
     * @Then /^there should be (\d+) profiles? named "(.+)"$/
     */
    public function assertProfileCount(int $count, string $name): void
    {
        Assert::assertCount($count, array_filter(
            Profile::getProfiles($this->getDefaultLangId()),
            static fn (array $profile): bool => $profile['name'] === $name
        ));
    }
}
