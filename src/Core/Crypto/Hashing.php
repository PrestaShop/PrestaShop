<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Crypto;

/**
 * Class Hashing to manage hash and crypto of user (clients/merchants) passwords.
 */
class Hashing
{
    /** @var array should contain hashing methods */
    private $hashMethods = [];

    /**
     * Check if it's the first function of the array that was used for hashing.
     *
     * @param string $passwd The password you want to check
     * @param string $hash The hash you want to check
     * @param string $staticSalt A static salt
     *
     * @return bool Result of the verify function
     *
     * @phpstan-ignore disallowed.constant
     */
    public function isFirstHash($passwd, $hash, $staticSalt = _COOKIE_KEY_)
    {
        if (!count($this->hashMethods)) {
            $this->initHashMethods();
        }

        $closure = reset($this->hashMethods);

        return $closure['verify']($passwd, $hash, $staticSalt);
    }

    /**
     * Iterate on hash_methods array and return true if it matches.
     *
     * @param string $passwd The password you want to check
     * @param string $hash The hash you want to check
     * @param string $staticSalt A static salt
     *
     * @return bool `true` is returned if the function find a match else false
     *
     * @phpstan-ignore disallowed.constant
     */
    public function checkHash($passwd, $hash, $staticSalt = _COOKIE_KEY_)
    {
        if (!count($this->hashMethods)) {
            $this->initHashMethods();
        }

        foreach ($this->hashMethods as $closure) {
            if ($closure['verify']($passwd, $hash, $staticSalt)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Hash the `$plaintextPassword` string and return the result of the 1st hashing method
     * contained in PrestaShop\PrestaShop\Core\Crypto\Hashing::hash_methods.
     *
     * @param string $plaintextPassword The password you want to hash
     * @param string $staticSalt The static salt
     *
     * @return string
     *
     * @phpstan-ignore disallowed.constant
     */
    public function hash($plaintextPassword, $staticSalt = _COOKIE_KEY_)
    {
        if (!count($this->hashMethods)) {
            $this->initHashMethods();
        }

        $closure = reset($this->hashMethods);

        return $closure['hash']($plaintextPassword, $staticSalt, $closure['option']);
    }

    /**
     * Init $hash_methods.
     */
    private function initHashMethods()
    {
        $this->hashMethods = [
            'bcrypt' => [
                'option' => [],
                'hash' => function ($passwd, $staticSalt, $option) {
                    /* @phpstan-ignore-next-line */
                    return password_hash($passwd, PASSWORD_BCRYPT);
                },
                'verify' => function ($passwd, $hash, $staticSalt) {
                    /*
                     * Prevent enumeration because nothing happens
                     * when there is no, or an invalid hash.
                     * Also, change the password to be sure it's not maching
                     * the new hash.
                     * The new hash is equal to 'test' in BCRYPT context.
                     */
                    if (empty($hash)) {
                        $hash = '$2y$10$azRqq.pN0OlWjeVfVMZXOOwqYAx1hMfme6ZnDV.27grGOEZvG.uAO';
                        $passwd = 'wrongPassword';
                    }

                    /*
                     * Argon2id hashes are handled by the argon2id
                     * method; password_verify() would otherwise run a
                     * second full Argon2id verification here. Imported
                     * $2a$/$2b$ hashes are not affected and keep
                     * verifying as before.
                     */
                    if (str_starts_with((string) $hash, '$argon2id$')) {
                        return false;
                    }

                    return password_verify($passwd, $hash);
                },
            ],
            'md5' => [
                'option' => [],
                'hash' => function ($passwd, $staticSalt, $option) {
                    return md5($staticSalt . $passwd);
                },
                'verify' => function ($passwd, $hash, $staticSalt) {
                    return md5($staticSalt . $passwd) === $hash;
                },
            ],
        ];

        /*
         * Argon2id becomes the first method when PHP was compiled with
         * Argon2 support, so new hashes use it and existing bcrypt/MD5
         * hashes are transparently rehashed at login (see isFirstHash()).
         * The defined() check is required: without Argon2 support the
         * PASSWORD_ARGON2ID constant does not exist at all, and bcrypt
         * simply remains the first method as before.
         */
        if (defined('PASSWORD_ARGON2ID')) {
            $this->hashMethods = [
                'argon2id' => [
                    /*
                     * OWASP minimum parameters instead of the PHP
                     * defaults (m=65536, t=4): Hashing::hash() is also
                     * called for CSRF tokens (Tools::getToken()) and
                     * cache keys (Tools::hashIV()), where the defaults
                     * would multiply the cost of every front page.
                     * These parameters cost about as much as the
                     * current bcrypt default.
                     */
                    'option' => [
                        'memory_cost' => 19456,
                        'time_cost' => 2,
                        'threads' => 1,
                    ],
                    'hash' => function ($passwd, $staticSalt, $option) {
                        /* @phpstan-ignore-next-line */
                        return password_hash($passwd, PASSWORD_ARGON2ID, $option);
                    },
                    'verify' => function ($passwd, $hash, $staticSalt) {
                        /*
                         * Same enumeration guard as bcrypt above: run a real
                         * Argon2id verification against a dummy hash when
                         * there is no, or an invalid hash. The dummy is a
                         * syntactically valid Argon2id hash matching no known
                         * password, and the password is replaced as well.
                         *
                         * The algorithm check matters because
                         * password_verify() accepts every algorithm: without
                         * it, a bcrypt hash would count as a first hash and
                         * would never be rehashed to Argon2id.
                         */
                        if (empty($hash)) {
                            $hash = '$argon2id$v=19$m=19456,t=2,p=1$ZHVtbXktc2FsdC0xMjM0NQ$AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';
                            $passwd = 'wrongPassword';
                        }

                        return 'argon2id' === password_get_info($hash)['algoName']
                            && password_verify($passwd, $hash);
                    },
                ],
            ] + $this->hashMethods;
        }
    }
}
