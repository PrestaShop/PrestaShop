<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

use Symfony\Component\VarDumper\VarDumper;

if (!function_exists('dump')) {
    function dump($var)
    {
        foreach (func_get_args() as $var) {
            VarDumper::dump($var);
        }
    }
}

/**
 * Escapes a value written between quotes in an SQL query.
 * Never use it for an identifier (table, column, alias): use bqSQL().
 *
 * @param string $string SQL data which will be injected into SQL query
 * @param bool $htmlOK Does data contain HTML code ? (optional)
 * @return string Sanitized data
 */
function pSQL($string, $htmlOK = false)
{
    return Db::getInstance()->escape($string, $htmlOK);
}

/**
 * Escapes an identifier (table, column, alias) written between backticks in an SQL query.
 * Never use it for a value: use pSQL().
 *
 * @param string $string Identifier, without its surrounding backticks
 * @return string
 */
function bqSQL($string)
{
    // In a backtick-quoted identifier a backslash escapes nothing: the backtick must be doubled.
    return str_replace('`', '``', pSQL($string));
}

function displayFatalError()
{
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], array(E_ERROR, E_PARSE, E_COMPILE_ERROR))) {
        echo '[PrestaShop] Fatal error in module file: '.$error['file'].':'.$error['line'].'<br />'.$error['message'];
    }
}
