<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Translation\Constraints;

use Exception;
use PrestaShopBundle\Entity\Translation;
use PrestaShopBundle\Translation\Translator;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class PassVsprintfValidator extends ConstraintValidator
{
    public function validate($translation, Constraint $constraint)
    {
        if (!$constraint instanceof PassVsprintf) {
            throw new UnexpectedTypeException($constraint, 'PrestaShopBundle\Translation\Constraints\PassVsprintf');
        }

        if (!$translation instanceof Translation) {
            throw new UnexpectedTypeException($translation, 'PrestaShopBundle\Entity\Translation');
        }

        // The translator only replaces named %param% placeholders when the source has some, otherwise it uses vsprintf()
        $hasNamedParameters = 1 === preg_match(Translator::$regexClassicParams, $translation->getKey());
        $sourceArgumentCount = $this->countArgumentsOfTranslation($translation->getKey(), $hasNamedParameters);
        $translatedString = $translation->getTranslation();

        if (0 === $sourceArgumentCount) {
            // Without source format specifiers, the translator never calls vsprintf().
            // Do not mistake percentages followed by prose ("10 % de remise") for arguments.
            $translatedString = preg_replace('/(?<=\d)\h*%\h*(?=\p{L}(?:\p{L}|[\'’]\p{L}))/u', '', $translatedString);
            if (null === $translatedString) {
                throw new Exception('Preg_replace failed');
            }
        }

        if ($sourceArgumentCount != $this->countArgumentsOfTranslation($translatedString, $hasNamedParameters)) {
            $this->context->buildViolation($constraint->message)
                ->addViolation();
        }
    }

    private function countArgumentsOfTranslation(string $property, bool $hasNamedParameters): int
    {
        if (empty($property)) {
            return 0;
        }
        if ($hasNamedParameters) {
            // Named %param% placeholders are replaced with strtr(), not vsprintf(), so a % right after one
            // ("%value%% of") stays a literal sign unless it opens the next named placeholder
            $property = preg_replace('/%\w+%(?:%(?!\w+%))?/', '', $property);
            if (null === $property) {
                throw new Exception('Preg_replace failed');
            }
        }
        $matches = [];
        if (preg_match_all(Translator::$regexSprintfParams, $property, $matches) === false) {
            throw new Exception('Preg_match failed');
        }

        return count($matches[0]);
    }
}
