<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Unit\Core\ConstraintValidator;

use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\CustomerName;
use PrestaShop\PrestaShop\Core\ConstraintValidator\CustomerNameValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

class CustomerNameValidatorTest extends ConstraintValidatorTestCase
{
    /**
     * @return array
     */
    public function getInvalidCharacters()
    {
        return [
            ['0'], ['1'], ['2'], ['3'], ['4'],
            ['5'], ['6'], ['7'], ['8'], ['9'],
            ['!'], ['<'], ['>'], [','], [';'],
            ['?'], ['='], ['+'], ['('], [')'],
            ['/'], ['\\'], ['@'], ['#'], ['"'],
            ['°'], ['*'], ['`'], ['{'], ['}'],
            ['_'], ['^'], ['$'], ['%'], [':'],
            ['¤'], ['['], [']'], ['|'], ['.'],
            ['。'], ['.  '], ['。  '],
        ];
    }

    /**
     * @return array
     */
    public function getValidCharactersWithSpaces()
    {
        return [
            ['. '], ['。 '],
        ];
    }

    /**
     * @return array
     */
    public function getValidCharacters()
    {
        return [
            ['.'], ['。'],
        ];
    }

    /**
     * @return array
     */
    public function getPunctuationOnlyNames()
    {
        return [
            ['-'], ['--'], ['- -'], ["'"], ["''"],
            ["-'-"], [' - '], [' '], ["\t"], ['. .'],
        ];
    }

    /**
     * @return array
     */
    public function getValidNames()
    {
        return [
            ['E'], ['Li'], ['Xu Li'], ["O'Brien"], ['Jean-Luc'],
            ['Ann-Marie'], ['李'], ['Þór'], ['van der Berg'], ['D. Smith'],
        ];
    }

    /**
     * @dataProvider getPunctuationOnlyNames
     *
     * @param string $input
     */
    public function testIfFailsWhenNameContainsNoLetter($input)
    {
        $this->validator->validate($input, new CustomerName());

        $this->buildViolation((new CustomerName())->message)
            ->assertRaised()
        ;
    }

    /**
     * @dataProvider getValidNames
     *
     * @param string $input
     */
    public function testIfSucceedsWhenNameContainsALetter($input)
    {
        $this->validator->validate($input, new CustomerName());

        $this->assertNoViolation();
    }

    public function testIfFailsWhenInputIsOnlyBlank()
    {
        $this->validator->validate(' ', new CustomerName());

        $this->buildViolation((new CustomerName())->message)
            ->assertRaised()
        ;
    }

    /**
     * @param string $invalidChar
     */
    #[DataProvider('getInvalidCharacters')]
    public function testIfFailsWhenBadCharactersAreGiven($invalidChar)
    {
        $input = 'AZE' . $invalidChar . 'RTY';
        $this->validator->validate($input, new CustomerName());

        $this->buildViolation((new CustomerName())->message)
            ->assertRaised()
        ;
    }

    /**
     * @param string $invalidChar
     */
    #[DataProvider('getValidCharactersWithSpaces')]
    public function testIfFailsWhenSpacedPointsAreFinal($invalidChar)
    {
        $input = 'AZERTY' . $invalidChar;
        $this->validator->validate($input, new CustomerName());

        $this->buildViolation((new CustomerName())->message)
            ->assertRaised()
        ;
    }

    /**
     * @param string $invalidChar
     */
    #[DataProvider('getValidCharacters')]
    public function testIfFailsWhenDoublePoints($invalidChar)
    {
        $input = 'AZE' . $invalidChar . 'RTY' . $invalidChar;
        $this->validator->validate($input, new CustomerName());

        $this->buildViolation((new CustomerName())->message)
            ->assertRaised()
        ;
    }

    public function testIfSucceedsWhenNoPoints()
    {
        $input = 'AZERTY';
        $this->validator->validate($input, new CustomerName());

        $this->assertNoViolation();
    }

    /**
     * @param string $validChar
     */
    #[DataProvider('getValidCharacters')]
    public function testIfSucceedsWhenPointsAreFinal($validChar)
    {
        $input = 'AZERTY' . $validChar;
        $this->validator->validate($input, new CustomerName());

        $this->assertNoViolation();
    }

    /**
     * @param string $validChar
     */
    #[DataProvider('getValidCharactersWithSpaces')]
    public function testIfSucceedsWhenPointsWithSpacesAreGiven($validChar)
    {
        $input = 'AZE' . $validChar . 'RTY';
        $this->validator->validate($input, new CustomerName());

        $this->assertNoViolation();
    }

    protected function createValidator()
    {
        return new CustomerNameValidator();
    }
}
