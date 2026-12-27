<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\ApiPlatform\Metadata;

use ApiPlatform\Exception\InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\AddProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\UpdateProductCommand;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCommand;
use PrestaShopBundle\ApiPlatform\Processor\CommandProcessor;

class CQRSCommandTest extends TestCase
{
    public const VALID_COMMAND_CLASS = AddProductCommand::class;
    public const OTHER_VALID_COMMAND_CLASS = UpdateProductCommand::class;
    public const INVALID_COMMAND_CLASS = 'My\\Namespace\\MyCommand';

    public function testDefaultConstructor(): void
    {
        // Without any parameters
        $operation = new CQRSCommand();
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertNull($operation->getProvider());
        $this->assertEquals(CQRSCommand::METHOD_POST, $operation->getMethod());
        $this->assertEquals([], $operation->getExtraProperties());
        $this->assertEquals(['json'], $operation->getFormats());

        // With positioned parameters
        $operation = new CQRSCommand(CQRSCommand::METHOD_PUT, '/uri');
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertNull($operation->getProvider());
        $this->assertEquals(CQRSCommand::METHOD_PUT, $operation->getMethod());
        $this->assertEquals('/uri', $operation->getUriTemplate());
        $this->assertEquals([], $operation->getExtraProperties());
        $this->assertEquals(['json'], $operation->getFormats());

        // With named parameters
        $operation = new CQRSCommand(
            formats: ['json', 'html'],
            extraProperties: ['scopes' => ['test']]
        );
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertNull($operation->getProvider());
        $this->assertEquals(['scopes' => ['test']], $operation->getExtraProperties());
        $this->assertEquals(['json', 'html'], $operation->getFormats());
    }

    public function testScopes(): void
    {
        // Scopes parameters in constructor
        $operation = new CQRSCommand(
            scopes: ['test', 'test2']
        );
        $this->assertEquals(['scopes' => ['test', 'test2']], $operation->getExtraProperties());
        $this->assertEquals(['test', 'test2'], $operation->getScopes());

        // Extra properties parameters in constructor
        $operation = new CQRSCommand(
            extraProperties: ['scopes' => ['test']]
        );
        $this->assertEquals(['scopes' => ['test']], $operation->getExtraProperties());
        $this->assertEquals(['test'], $operation->getScopes());

        // Extra properties AND scopes parameters in constructor, both values get merged but remain unique
        $operation = new CQRSCommand(
            extraProperties: ['scopes' => ['test', 'test1']],
            scopes: ['test', 'test2'],
        );
        $this->assertEquals(['scopes' => ['test', 'test1', 'test2']], $operation->getExtraProperties());
        $this->assertEquals(['test', 'test1', 'test2'], $operation->getScopes());

        // Use with method, returned object is a clone All values are replaced
        $operation2 = $operation->withScopes(['test3']);
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['scopes' => ['test3']], $operation2->getExtraProperties());
        $this->assertEquals(['test3'], $operation2->getScopes());
        // Initial operation not modified of course
        $this->assertEquals(['scopes' => ['test', 'test1', 'test2']], $operation->getExtraProperties());
        $this->assertEquals(['test', 'test1', 'test2'], $operation->getScopes());
    }

    public function testCQRSCommand(): void
    {
        // CQRS command parameters in constructor
        $operation = new CQRSCommand(
            CQRSCommand: self::VALID_COMMAND_CLASS,
        );
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertNull($operation->getProvider());
        $this->assertEquals(['CQRSCommand' => self::VALID_COMMAND_CLASS], $operation->getExtraProperties());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getCQRSCommand());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getInput());

        // Extra properties parameters in constructor
        $operation = new CQRSCommand(
            extraProperties: ['CQRSCommand' => self::VALID_COMMAND_CLASS],
        );
        $this->assertEquals(['CQRSCommand' => self::VALID_COMMAND_CLASS], $operation->getExtraProperties());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getCQRSCommand());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getInput());

        // Extra properties AND CQRS query parameters in constructor, both values are equals no problem
        $operation = new CQRSCommand(
            extraProperties: ['CQRSCommand' => self::VALID_COMMAND_CLASS],
            CQRSCommand: self::VALID_COMMAND_CLASS,
        );
        $this->assertEquals(['CQRSCommand' => self::VALID_COMMAND_CLASS], $operation->getExtraProperties());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getCQRSCommand());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getInput());

        // Use with method, returned object is a clone All values are replaced
        $operation2 = $operation->withCQRSCommand(self::OTHER_VALID_COMMAND_CLASS);
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['CQRSCommand' => self::OTHER_VALID_COMMAND_CLASS], $operation2->getExtraProperties());
        $this->assertEquals(self::OTHER_VALID_COMMAND_CLASS, $operation2->getCQRSCommand());
        $this->assertEquals(self::OTHER_VALID_COMMAND_CLASS, $operation2->getInput());

        // Initial operation not modified of course
        $this->assertEquals(['CQRSCommand' => self::VALID_COMMAND_CLASS], $operation->getExtraProperties());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getCQRSCommand());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getInput());

        // When input is manually specified it is kept over the CQRSCommand
        $operationInput = new CQRSCommand(
            input: self::OTHER_VALID_COMMAND_CLASS,
            CQRSCommand: self::VALID_COMMAND_CLASS,
        );
        $this->assertEquals(['CQRSCommand' => self::VALID_COMMAND_CLASS], $operationInput->getExtraProperties());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operationInput->getCQRSCommand());
        $this->assertEquals(self::OTHER_VALID_COMMAND_CLASS, $operationInput->getInput());
        // Clone value keeps the initial different input value
        $operationInput2 = $operationInput->withCQRSCommand('My\\Namespace\\MyThirdCommand');
        $this->assertNotEquals($operationInput2, $operationInput);
        $this->assertEquals(['CQRSCommand' => 'My\\Namespace\\MyThirdCommand'], $operationInput2->getExtraProperties());
        $this->assertEquals('My\\Namespace\\MyThirdCommand', $operationInput2->getCQRSCommand());
        $this->assertEquals(self::OTHER_VALID_COMMAND_CLASS, $operationInput2->getInput());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['CQRSCommand' => self::VALID_COMMAND_CLASS],
                CQRSCommand: self::OTHER_VALID_COMMAND_CLASS,
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property CQRSCommand and a CQRSCommand argument that are different is invalid', $caughtException->getMessage());

        // CQRS command parameters in constructor that does not exist is not forced as the input
        $operation = new CQRSCommand(
            CQRSCommand: self::INVALID_COMMAND_CLASS,
        );
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertNull($operation->getProvider());
        $this->assertEquals(['CQRSCommand' => self::INVALID_COMMAND_CLASS], $operation->getExtraProperties());
        $this->assertEquals(self::INVALID_COMMAND_CLASS, $operation->getCQRSCommand());
        $this->assertNull($operation->getInput());
    }

    public function testCQRSCommandMapping(): void
    {
        // CQRS query mapping parameters in constructor
        $commandMapping = ['[id]' => '[queryId]'];
        $operation = new CQRSCommand(
            CQRSCommandMapping: $commandMapping,
        );

        $this->assertEquals(['CQRSCommandMapping' => $commandMapping], $operation->getExtraProperties());
        $this->assertEquals($commandMapping, $operation->getCQRSCommandMapping());

        // Extra properties parameters in constructor
        $operation = new CQRSCommand(
            extraProperties: ['CQRSCommandMapping' => $commandMapping],
        );
        $this->assertEquals(['CQRSCommandMapping' => $commandMapping], $operation->getExtraProperties());
        $this->assertEquals($commandMapping, $operation->getCQRSCommandMapping());

        // Extra properties AND CQRS query mapping parameters in constructor, both values are equals no problem
        $operation = new CQRSCommand(
            extraProperties: ['CQRSCommandMapping' => $commandMapping],
            CQRSCommandMapping: $commandMapping,
        );
        $this->assertEquals(['CQRSCommandMapping' => $commandMapping], $operation->getExtraProperties());
        $this->assertEquals($commandMapping, $operation->getCQRSCommandMapping());

        // Use with method, returned object is a clone All values are replaced
        $newCommandMapping = ['[queryId' => '[valueObjectId]'];
        $operation2 = $operation->withCQRSCommandMapping($newCommandMapping);
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['CQRSCommandMapping' => $newCommandMapping], $operation2->getExtraProperties());
        $this->assertEquals($newCommandMapping, $operation2->getCQRSCommandMapping());
        // Initial operation not modified of course
        $this->assertEquals(['CQRSCommandMapping' => $commandMapping], $operation->getExtraProperties());
        $this->assertEquals($commandMapping, $operation->getCQRSCommandMapping());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['CQRSCommandMapping' => $commandMapping],
                CQRSCommandMapping: $newCommandMapping,
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property CQRSCommandMapping and a CQRSCommandMapping argument that are different is invalid', $caughtException->getMessage());
    }

    public function testCQRSQuery(): void
    {
        // CQRS query parameters in constructor
        $operation = new CQRSCommand(
            CQRSQuery: 'My\\Namespace\\MyQuery',
        );
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertEquals(null, $operation->getProvider());
        $this->assertEquals(['CQRSQuery' => 'My\\Namespace\\MyQuery'], $operation->getExtraProperties());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation->getCQRSQuery());

        // Extra properties parameters in constructor
        $operation = new CQRSCommand(
            extraProperties: ['CQRSQuery' => 'My\\Namespace\\MyQuery'],
        );
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertEquals(null, $operation->getProvider());
        $this->assertEquals(['CQRSQuery' => 'My\\Namespace\\MyQuery'], $operation->getExtraProperties());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation->getCQRSQuery());

        // Extra properties AND CQRS query parameters in constructor, both values are equals no problem
        $operation = new CQRSCommand(
            extraProperties: ['CQRSQuery' => 'My\\Namespace\\MyQuery'],
            CQRSQuery: 'My\\Namespace\\MyQuery',
        );
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertEquals(null, $operation->getProvider());
        $this->assertEquals(['CQRSQuery' => 'My\\Namespace\\MyQuery'], $operation->getExtraProperties());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation->getCQRSQuery());

        // Use with method, returned object is a clone All values are replaced
        $operation2 = $operation->withCQRSQuery('My\\Namespace\\MyOtherQuery');
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['CQRSQuery' => 'My\\Namespace\\MyOtherQuery'], $operation2->getExtraProperties());
        $this->assertEquals('My\\Namespace\\MyOtherQuery', $operation2->getCQRSQuery());
        // Initial operation not modified of course
        $this->assertEquals(['CQRSQuery' => 'My\\Namespace\\MyQuery'], $operation->getExtraProperties());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation->getCQRSQuery());

        $operation = new CQRSCommand();
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertNull($operation->getProvider());
        $this->assertArrayNotHasKey('CQRSQuery', $operation->getExtraProperties());
        $this->assertNull($operation->getCQRSQuery());

        $operation3 = $operation->withCQRSQuery('My\\Namespace\\MyQuery');
        $this->assertEquals(CommandProcessor::class, $operation3->getProcessor());
        $this->assertEquals(null, $operation3->getProvider());
        $this->assertEquals(['CQRSQuery' => 'My\\Namespace\\MyQuery'], $operation3->getExtraProperties());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation3->getCQRSQuery());
        // And initial operation as not modified of course
        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertNull($operation->getProvider());
        $this->assertArrayNotHasKey('CQRSQuery', $operation->getExtraProperties());
        $this->assertNull($operation->getCQRSQuery());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['CQRSQuery' => 'My\\Namespace\\MyQuery'],
                CQRSQuery: 'My\\Namespace\\MyOtherQuery',
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property CQRSQuery and a CQRSQuery argument that are different is invalid', $caughtException->getMessage());
    }

    public function testCQRSQueryMapping(): void
    {
        // CQRS query mapping parameters in constructor
        $queryMapping = ['[id]' => '[queryId]'];
        $operation = new CQRSCommand(
            CQRSQueryMapping: $queryMapping,
        );

        $this->assertEquals(['CQRSQueryMapping' => $queryMapping], $operation->getExtraProperties());
        $this->assertEquals($queryMapping, $operation->getCQRSQueryMapping());

        // Extra properties parameters in constructor
        $operation = new CQRSCommand(
            extraProperties: ['CQRSQueryMapping' => $queryMapping],
        );
        $this->assertEquals(['CQRSQueryMapping' => $queryMapping], $operation->getExtraProperties());
        $this->assertEquals($queryMapping, $operation->getCQRSQueryMapping());

        // Extra properties AND CQRS query mapping parameters in constructor, both values are equals no problem
        $operation = new CQRSCommand(
            extraProperties: ['CQRSQueryMapping' => $queryMapping],
            CQRSQueryMapping: $queryMapping,
        );
        $this->assertEquals(['CQRSQueryMapping' => $queryMapping], $operation->getExtraProperties());
        $this->assertEquals($queryMapping, $operation->getCQRSQueryMapping());

        // Use with method, returned object is a clone All values are replaced
        $newMapping = ['[queryId' => '[valueObjectId]'];
        $operation2 = $operation->withCQRSQueryMapping($newMapping);
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['CQRSQueryMapping' => $newMapping], $operation2->getExtraProperties());
        $this->assertEquals($newMapping, $operation2->getCQRSQueryMapping());
        // Initial operation not modified of course
        $this->assertEquals(['CQRSQueryMapping' => $queryMapping], $operation->getExtraProperties());
        $this->assertEquals($queryMapping, $operation->getCQRSQueryMapping());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['CQRSQueryMapping' => $queryMapping],
                CQRSQueryMapping: $newMapping,
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property CQRSQueryMapping and a CQRSQueryMapping argument that are different is invalid', $caughtException->getMessage());
    }

    public function testApiResourceMapping(): void
    {
        // Api resource mapping parameters in constructor
        $resourceMapping = ['[id]' => '[queryId]'];
        $operation = new CQRSCommand(
            ApiResourceMapping: $resourceMapping,
        );

        $this->assertEquals(['ApiResourceMapping' => $resourceMapping], $operation->getExtraProperties());
        $this->assertEquals($resourceMapping, $operation->getApiResourceMapping());

        // Extra properties parameters in constructor
        $operation = new CQRSCommand(
            extraProperties: ['ApiResourceMapping' => $resourceMapping],
        );
        $this->assertEquals(['ApiResourceMapping' => $resourceMapping], $operation->getExtraProperties());
        $this->assertEquals($resourceMapping, $operation->getApiResourceMapping());

        // Extra properties AND Api resource mapping parameters in constructor, both values are equals no problem
        $operation = new CQRSCommand(
            extraProperties: ['ApiResourceMapping' => $resourceMapping],
            ApiResourceMapping: $resourceMapping,
        );
        $this->assertEquals(['ApiResourceMapping' => $resourceMapping], $operation->getExtraProperties());
        $this->assertEquals($resourceMapping, $operation->getApiResourceMapping());

        // Use with method, returned object is a clone All values are replaced
        $newMapping = ['[queryId' => '[valueObjectId]'];
        $operation2 = $operation->withApiResourceMapping($newMapping);
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['ApiResourceMapping' => $newMapping], $operation2->getExtraProperties());
        $this->assertEquals($newMapping, $operation2->getApiResourceMapping());
        // Initial operation not modified of course
        $this->assertEquals(['ApiResourceMapping' => $resourceMapping], $operation->getExtraProperties());
        $this->assertEquals($resourceMapping, $operation->getApiResourceMapping());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['ApiResourceMapping' => $resourceMapping],
                ApiResourceMapping: $newMapping,
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property ApiResourceMapping and a ApiResourceMapping argument that are different is invalid', $caughtException->getMessage());
    }

    public function testMultipleArguments(): void
    {
        $resourceMapping = ['[id]' => '[queryId]'];
        $queryMapping = ['[id]' => '[queryId]'];
        $commandMapping = ['[uriId]' => ['commandId']];
        $operation = new CQRSCommand(
            extraProperties: [
                'CQRSQuery' => 'My\\Namespace\\MyQuery',
                'scopes' => ['master_scope'],
                'CQRSCommandMapping' => $commandMapping,
            ],
            CQRSCommand: self::VALID_COMMAND_CLASS,
            scopes: ['scope1', 'scope2'],
            CQRSQueryMapping: $queryMapping,
            ApiResourceMapping: $resourceMapping,
        );

        $this->assertEquals(CommandProcessor::class, $operation->getProcessor());
        $this->assertEquals(null, $operation->getProvider());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation->getCQRSQuery());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getCQRSCommand());
        $this->assertEquals($commandMapping, $operation->getCQRSCommandMapping());
        $this->assertEquals($queryMapping, $operation->getCQRSQueryMapping());
        $this->assertEquals($resourceMapping, $operation->getApiResourceMapping());
        $this->assertEquals(['master_scope', 'scope1', 'scope2'], $operation->getScopes());
        $this->assertEquals([
            'CQRSQuery' => 'My\\Namespace\\MyQuery',
            'CQRSCommand' => self::VALID_COMMAND_CLASS,
            'scopes' => ['master_scope', 'scope1', 'scope2'],
            'CQRSQueryMapping' => $queryMapping,
            'ApiResourceMapping' => $resourceMapping,
            'CQRSCommandMapping' => $commandMapping,
        ], $operation->getExtraProperties());

        // Using with clones the object, only one extra parameter is modified
        $operation2 = $operation->withCQRSCommand('My\\Namespace\\MyNewCommand');
        $operation3 = $operation2->withScopes(['scope3']);
        $this->assertNotEquals($operation2, $operation);
        $this->assertNotEquals($operation2, $operation3);
        $this->assertNotEquals($operation3, $operation);

        // Check first clone operation2
        $this->assertEquals(CommandProcessor::class, $operation2->getProcessor());
        $this->assertEquals(null, $operation2->getProvider());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation2->getCQRSQuery());
        $this->assertEquals('My\\Namespace\\MyNewCommand', $operation2->getCQRSCommand());
        $this->assertEquals($commandMapping, $operation2->getCQRSCommandMapping());
        $this->assertEquals($queryMapping, $operation2->getCQRSQueryMapping());
        $this->assertEquals($resourceMapping, $operation2->getApiResourceMapping());
        $this->assertEquals(['master_scope', 'scope1', 'scope2'], $operation2->getScopes());
        $this->assertEquals([
            'CQRSQuery' => 'My\\Namespace\\MyQuery',
            'CQRSCommand' => 'My\\Namespace\\MyNewCommand',
            'scopes' => ['master_scope', 'scope1', 'scope2'],
            'CQRSQueryMapping' => $queryMapping,
            'ApiResourceMapping' => $resourceMapping,
            'CQRSCommandMapping' => $commandMapping,
        ], $operation2->getExtraProperties());

        // Check second clone operation3
        $this->assertEquals(CommandProcessor::class, $operation3->getProcessor());
        $this->assertEquals(null, $operation3->getProvider());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation3->getCQRSQuery());
        $this->assertEquals('My\\Namespace\\MyNewCommand', $operation3->getCQRSCommand());
        $this->assertEquals($commandMapping, $operation3->getCQRSCommandMapping());
        $this->assertEquals($queryMapping, $operation3->getCQRSQueryMapping());
        $this->assertEquals($resourceMapping, $operation3->getApiResourceMapping());
        $this->assertEquals(['scope3'], $operation3->getScopes());
        $this->assertEquals([
            'CQRSQuery' => 'My\\Namespace\\MyQuery',
            'CQRSCommand' => 'My\\Namespace\\MyNewCommand',
            'scopes' => ['scope3'],
            'CQRSQueryMapping' => $queryMapping,
            'ApiResourceMapping' => $resourceMapping,
            'CQRSCommandMapping' => $commandMapping,
        ], $operation3->getExtraProperties());

        // The original object has not been modified
        $this->assertEquals(null, $operation->getProvider());
        $this->assertEquals('My\\Namespace\\MyQuery', $operation->getCQRSQuery());
        $this->assertEquals(self::VALID_COMMAND_CLASS, $operation->getCQRSCommand());
        $this->assertEquals($commandMapping, $operation->getCQRSCommandMapping());
        $this->assertEquals($queryMapping, $operation->getCQRSQueryMapping());
        $this->assertEquals($resourceMapping, $operation->getApiResourceMapping());
        $this->assertEquals(['master_scope', 'scope1', 'scope2'], $operation->getScopes());
        $this->assertEquals([
            'CQRSQuery' => 'My\\Namespace\\MyQuery',
            'CQRSCommand' => self::VALID_COMMAND_CLASS,
            'scopes' => ['master_scope', 'scope1', 'scope2'],
            'CQRSQueryMapping' => $queryMapping,
            'ApiResourceMapping' => $resourceMapping,
            'CQRSCommandMapping' => $commandMapping,
        ], $operation->getExtraProperties());
    }

    public function testExperimentalOperation(): void
    {
        // Default value is false (no extra property added)
        $operation = new CQRSCommand();
        $this->assertEquals([], $operation->getExtraProperties());
        $this->assertEquals(false, $operation->getExperimentalOperation());

        // Scopes parameters in constructor
        $operation = new CQRSCommand(
            experimentalOperation: true,
        );
        $this->assertEquals(['experimentalOperation' => true], $operation->getExtraProperties());
        $this->assertEquals(true, $operation->getExperimentalOperation());

        // Extra properties parameters in constructor
        $operation = new CQRSCommand(
            extraProperties: ['experimentalOperation' => false]
        );
        $this->assertEquals(['experimentalOperation' => false], $operation->getExtraProperties());
        $this->assertEquals(false, $operation->getExperimentalOperation());

        // Extra properties AND scopes parameters in constructor, both values get merged but remain unique
        $operation = new CQRSCommand(
            extraProperties: ['experimentalOperation' => true],
            experimentalOperation: true,
        );
        $this->assertEquals(['experimentalOperation' => true], $operation->getExtraProperties());
        $this->assertEquals(true, $operation->getExperimentalOperation());

        // Use with method, returned object is a clone All values are replaced
        $operation2 = $operation->withExperimentalOperation(false);
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['experimentalOperation' => false], $operation2->getExtraProperties());
        $this->assertEquals(false, $operation2->getExperimentalOperation());
        // Initial operation not modified of course
        $this->assertEquals(['experimentalOperation' => true], $operation->getExtraProperties());
        $this->assertEquals(true, $operation->getExperimentalOperation());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['experimentalOperation' => true],
                experimentalOperation: false,
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property experimentalOperation and a experimentalOperation argument that are different is invalid', $caughtException->getMessage());
    }

    public function testAllowEmptyBody(): void
    {
        // Default value is false (no extra property added)
        $operation = new CQRSCommand();
        $this->assertEquals([], $operation->getExtraProperties());
        $this->assertEquals(false, $operation->getAllowEmptyBody());

        // Scopes parameters in constructor
        $operation = new CQRSCommand(
            allowEmptyBody: true,
        );
        $this->assertEquals(['allowEmptyBody' => true], $operation->getExtraProperties());
        $this->assertEquals(true, $operation->getAllowEmptyBody());

        // Extra properties parameters in constructor
        $operation = new CQRSCommand(
            extraProperties: ['allowEmptyBody' => false]
        );
        $this->assertEquals(['allowEmptyBody' => false], $operation->getExtraProperties());
        $this->assertEquals(false, $operation->getAllowEmptyBody());

        // Extra properties AND scopes parameters in constructor, both values get merged but remain unique
        $operation = new CQRSCommand(
            extraProperties: ['allowEmptyBody' => true],
            allowEmptyBody: true,
        );
        $this->assertEquals(['allowEmptyBody' => true], $operation->getExtraProperties());
        $this->assertEquals(true, $operation->getAllowEmptyBody());

        // Use with method, returned object is a clone All values are replaced
        $operation2 = $operation->withallowEmptyBody(false);
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['allowEmptyBody' => false], $operation2->getExtraProperties());
        $this->assertEquals(false, $operation2->getAllowEmptyBody());
        // Initial operation not modified of course
        $this->assertEquals(['allowEmptyBody' => true], $operation->getExtraProperties());
        $this->assertEquals(true, $operation->getAllowEmptyBody());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['allowEmptyBody' => true],
                allowEmptyBody: false,
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property allowEmptyBody and a allowEmptyBody argument that are different is invalid', $caughtException->getMessage());
    }

    public function testMinVersion(): void
    {
        // Default value is null (no extra property added)
        $operation = new CQRSCommand();
        $this->assertEquals([], $operation->getExtraProperties());
        $this->assertNull($operation->getMinVersion());

        // minVersion parameter in constructor
        $operation = new CQRSCommand(
            minVersion: '9.2.0',
        );
        $this->assertEquals(['minVersion' => '9.2.0'], $operation->getExtraProperties());
        $this->assertEquals('9.2.0', $operation->getMinVersion());

        // Extra properties parameter in constructor
        $operation = new CQRSCommand(
            extraProperties: ['minVersion' => '9.2.0']
        );
        $this->assertEquals(['minVersion' => '9.2.0'], $operation->getExtraProperties());
        $this->assertEquals('9.2.0', $operation->getMinVersion());

        // Extra properties AND minVersion parameters in constructor, no conflict when values are equal
        $operation = new CQRSCommand(
            extraProperties: ['minVersion' => '9.2.0'],
            minVersion: '9.2.0',
        );
        $this->assertEquals(['minVersion' => '9.2.0'], $operation->getExtraProperties());
        $this->assertEquals('9.2.0', $operation->getMinVersion());

        // Use with method, returned object is a clone All values are replaced
        $operation2 = $operation->withMinVersion('9.3.0');
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['minVersion' => '9.3.0'], $operation2->getExtraProperties());
        $this->assertEquals('9.3.0', $operation2->getMinVersion());
        // Initial operation not modified of course
        $this->assertEquals(['minVersion' => '9.2.0'], $operation->getExtraProperties());
        $this->assertEquals('9.2.0', $operation->getMinVersion());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['minVersion' => '9.2.0'],
                minVersion: '9.2.1',
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property minVersion and a minVersion argument that are different is invalid', $caughtException->getMessage());
    }

    public function testMaxVersion(): void
    {
        // Default value is null (no extra property added)
        $operation = new CQRSCommand();
        $this->assertEquals([], $operation->getExtraProperties());
        $this->assertNull($operation->getMaxVersion());

        // maxVersion parameter in constructor
        $operation = new CQRSCommand(
            maxVersion: '9.2.0',
        );
        $this->assertEquals(['maxVersion' => '9.2.0'], $operation->getExtraProperties());
        $this->assertEquals('9.2.0', $operation->getMaxVersion());

        // Extra properties parameter in constructor
        $operation = new CQRSCommand(
            extraProperties: ['maxVersion' => '9.2.0']
        );
        $this->assertEquals(['maxVersion' => '9.2.0'], $operation->getExtraProperties());
        $this->assertEquals('9.2.0', $operation->getMaxVersion());

        // Extra properties AND maxVersion parameters in constructor, no conflict when values are equal
        $operation = new CQRSCommand(
            extraProperties: ['maxVersion' => '9.2.0'],
            maxVersion: '9.2.0',
        );
        $this->assertEquals(['maxVersion' => '9.2.0'], $operation->getExtraProperties());
        $this->assertEquals('9.2.0', $operation->getMaxVersion());

        // Use with method, returned object is a clone All values are replaced
        $operation2 = $operation->withMaxVersion('9.3.0');
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['maxVersion' => '9.3.0'], $operation2->getExtraProperties());
        $this->assertEquals('9.3.0', $operation2->getMaxVersion());
        // Initial operation not modified of course
        $this->assertEquals(['maxVersion' => '9.2.0'], $operation->getExtraProperties());
        $this->assertEquals('9.2.0', $operation->getMaxVersion());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['maxVersion' => '9.2.0'],
                maxVersion: '9.2.1',
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property maxVersion and a maxVersion argument that are different is invalid', $caughtException->getMessage());
    }

    public function testDefaultValues(): void
    {
        // Not defined by default
        $operation = new CQRSCommand();
        $this->assertEquals([], $operation->getDefaultValues());

        // Default values parameter in constructor
        $operation = new CQRSCommand(
            defaultValues: ['active' => true, 'grade' => 0],
        );
        $this->assertEquals(['defaultValues' => ['active' => true, 'grade' => 0]], $operation->getExtraProperties());
        $this->assertEquals(['active' => true, 'grade' => 0], $operation->getDefaultValues());

        // Extra properties parameter in constructor
        $operation = new CQRSCommand(
            extraProperties: ['defaultValues' => ['active' => true]],
        );
        $this->assertEquals(['defaultValues' => ['active' => true]], $operation->getExtraProperties());
        $this->assertEquals(['active' => true], $operation->getDefaultValues());

        // Extra properties AND default values parameters in constructor, both values are equals no problem
        $operation = new CQRSCommand(
            extraProperties: ['defaultValues' => ['active' => true]],
            defaultValues: ['active' => true],
        );
        $this->assertEquals(['defaultValues' => ['active' => true]], $operation->getExtraProperties());
        $this->assertEquals(['active' => true], $operation->getDefaultValues());

        // Use with method, returned object is a clone All values are replaced
        $operation2 = $operation->withDefaultValues(['grade' => 5]);
        $this->assertNotEquals($operation2, $operation);
        $this->assertEquals(['defaultValues' => ['grade' => 5]], $operation2->getExtraProperties());
        $this->assertEquals(['grade' => 5], $operation2->getDefaultValues());
        // Initial operation not modified of course
        $this->assertEquals(['defaultValues' => ['active' => true]], $operation->getExtraProperties());
        $this->assertEquals(['active' => true], $operation->getDefaultValues());

        // When both values are specified, but they are different trigger an exception
        $caughtException = null;
        try {
            new CQRSCommand(
                extraProperties: ['defaultValues' => ['active' => true]],
                defaultValues: ['active' => false],
            );
        } catch (InvalidArgumentException $e) {
            $caughtException = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertInstanceOf(InvalidArgumentException::class, $caughtException);
        $this->assertEquals('Specifying an extra property defaultValues and a defaultValues argument that are different is invalid', $caughtException->getMessage());
    }
}
