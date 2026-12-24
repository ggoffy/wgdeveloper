<?php

declare(strict_types=1);

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
*/

/**
 * wgDeveloper module for xoops
 *
 * @copyright    2026 XOOPS Project (https://xoops.org)
 * @license      GPL 2.0 or later
 * @package      wgdeveloper
 * @author       Goffy - Wedega Webdesign Gabor - Email:webmaster@wedega.com - Website:https://xoops.wedega.com
 */

use Xmf\Request;
use XoopsModules\Wgdeveloper;
use XoopsModules\Wgdeveloper\Constants;
use XoopsModules\Wgdeveloper\Common;

require_once __DIR__ . '/header.php';
$templateMain = 'wgdeveloper_admin_checklang.tpl';
// Get all request values
$op    = Request::getCmd('op', 'list');
$modId = Request::getInt('mod_id');
$start = Request::getInt('start');
$limit = Request::getInt('limit', $helper->getConfig('adminpager'));
$GLOBALS['xoopsTpl']->assign('start', $start);
$GLOBALS['xoopsTpl']->assign('limit', $limit);

// Define Stylesheet
$GLOBALS['xoTheme']->addStylesheet($style, null);

$GLOBALS['xoopsTpl']->assign('navigation', $adminObject->renderNavigation('checklang.php'));

$GLOBALS['xoopsTpl']->assign('wgdeveloper_url', \WGDEVELOPER_URL);
$GLOBALS['xoopsTpl']->assign('wgdeveloper_upload_url', \WGDEVELOPER_UPLOAD_URL);
$GLOBALS['xoopsTpl']->assign('wgdeveloper_assets_url', \WGDEVELOPER_ASSETS_URL);
$GLOBALS['xoopsTpl']->assign('wgdeveloper_icons32_url', \WGDEVELOPER_ICONS_URL . '/32');

$modNameArr = [];
$modDirArr  = [];
$moduleHandler = xoops_getHandler('module');
$modules = $moduleHandler->getObjects(null, true);
foreach ($modules as $module) {
    $modNameArr[$module->getVar('mid')] = $module->getVar('name');
    $modDirArr[$module->getVar('mid')]  = $module->getVar('dirname');
}
$formModules = $modulesHandler->getFormModules($modId, $modNameArr);
$GLOBALS['xoopsTpl']->assign('form_modules', $formModules->render());
$modSelected = $modId > 0;
$GLOBALS['xoopsTpl']->assign('mod_selected', $modSelected);
$GLOBALS['xoopsTpl']->assign('mod_id', $modId);

switch ($op) {
    case 'show':
    default:
        $GLOBALS['xoopsTpl']->assign('lang_exec', \_AM_WGDEVELOPER_CHECKLANG_EXEC);
        break;
    case 'exec':
        $GLOBALS['xoopsTpl']->assign('lang_exec', \_AM_WGDEVELOPER_CHECKLANG_RE_EXEC);
        if ($modId > 0) {
            $modDirname = $modDirArr[$modId] ?? '';
            $modPath    = \XOOPS_ROOT_PATH . '/modules/' . $modDirname;
            if ('' === $modDirname || !is_dir($modPath . '/language/english')) {
                \redirect_header('checklang.php', 3, \_AM_WGDEVELOPER_INVALID_PARAM);
            }
            $GLOBALS['xoopsTpl']->assign('clresults', checkLanguageConstants($modPath, \mb_strtoupper($modDirname)));
        }
        break;
}

require_once __DIR__ . '/footer.php';

function getUserDefinedConstants()
{
    $constants = get_defined_constants(true);

    return ($constants['user'] ?? []);
}


/**
 * Prüft, welche Konstanten aus language/english im Modul verwendet werden
 */
function checkLanguageConstants(string $modPath, string $dirUpper): array
{
    $modPath = str_replace('\\', '/', $modPath);
    $defines = []; // Konstante => Sprachdatei
    $used    = []; // Bezeichner => erste Fundstelle

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($modPath, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $fileInfo) {
        $file = str_replace('\\', '/', $fileInfo->getPathname());
        $rel  = mb_substr($file, mb_strlen($modPath) + 1);
        // nur php/tpl, keine anderen Sprachen als english
        if (!preg_match('/\.(php|tpl)$/i', $rel) || preg_match('#(^|/)language/(?!english/)#i', $rel)) {
            continue;
        }
        [$fileDefines, $identifiers] = analyzeFile($file, $dirUpper);

        if (0 === mb_strpos($rel, 'language/english/')) {
            foreach ($fileDefines as $name) {
                $defines[$name] = $defines[$name] ?? basename($file);
            }
        }
        foreach ($identifiers as $identifier) {
            $used[$identifier] = $used[$identifier] ?? $file;
        }
    }

    ksort($defines);
    $result = [];
    foreach ($defines as $name => $langFile) {
        $result[$langFile][] = [
            'define' => $name,
            'found'  => isset($used[$name]) ? 1 : 0,
            'first'  => $used[$name] ?? '',
        ];
    }
    ksort($result);

    return $result;
}

/**
 * Liefert [per define() definierte Namen, alle sonst verwendeten Bezeichner]
 */
function analyzeFile(string $file, string $dirUpper): array
{
    $code    = (string)file_get_contents($file);
    $defines = [];

    if ('tpl' === mb_strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
        $rest = preg_replace('/<\{\*.*?\*\}>/s', ' ', $code); // Smarty-Kommentare
    } else {
        // '_AM_' . $moduleDirNameUpper . '_X'  =>  '_AM_MODUL_X'
        $var  = '\$\w*dirname\w*upper\w*';
        $code = preg_replace('/([\'"])\s*\.\s*' . $var . '\s*\.\s*\1/i', $dirUpper, $code);
        $code = preg_replace('/\{' . $var . '\}/i', $dirUpper, $code);
        // 'CO_MODUL_' . 'WARNING'  =>  'CO_MODUL_WARNING'
        $code = preg_replace('/(' . preg_quote($dirUpper, '/') . '_?)([\'"])\s*\.\s*\2/', '$1', $code);

        $tokens = array_values(array_filter(token_get_all($code), static function ($token) {
            return !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
        }));

        $rest = '';
        foreach ($tokens as $i => $token) {
            $text = is_array($token) ? $token[1] : $token;
            $isDefineName = $i >= 2
                && is_array($token) && T_CONSTANT_ENCAPSED_STRING === $token[0]
                && '(' === $tokens[$i - 1]
                && is_array($tokens[$i - 2]) && 'define' === mb_strtolower(ltrim($tokens[$i - 2][1], '\\'))
                && ',' === ($tokens[$i + 1] ?? null);
            if ($isDefineName) {
                $defines[] = trim($text, '\'"');
            } else {
                $rest .= ' ' . $text;
            }
        }
    }
    preg_match_all('/[A-Za-z_]\w*/', $rest, $matches);

    return [$defines, array_unique($matches[0])];
}
