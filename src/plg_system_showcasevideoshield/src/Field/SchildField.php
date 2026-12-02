<?php

/**
 * Showcase Video Shield - badge with name, version, update date and help link (reads the installed manifest).
 *
 * @package    Showcase Video Shield
 * @copyright  (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed WITHOUT ANY WARRANTY.
 */

namespace SskExtensions\Plugin\System\Showcasevideoshield\Field;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Language\Text;

final class SchildField extends FormField
{
    protected $type = 'Schild';

    protected $hiddenLabel = true;

    protected function getLabel()
    {
        return '';
    }

    protected function getInput()
    {
        $daten = Installer::parseXMLInstallFile(JPATH_PLUGINS . '/system/showcasevideoshield/showcasevideoshield.xml') ?: [];
        $datum = !empty($daten['creationDate']) ? HTMLHelper::_('date', $daten['creationDate'], Text::_('DATE_FORMAT_LC4')) : '';
        $e     = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        return '<p class="ssk-ext-schild">'
            . '<span class="badge bg-secondary">' . $e('Showcase Video Shield') . ' · ' . $e(Text::sprintf('PLG_SYSTEM_SHOWCASEVIDEOSHIELD_SCHILD_VERSION', $daten['version'] ?? '?'))
            . ($datum !== '' ? ' · ' . $e(Text::sprintf('PLG_SYSTEM_SHOWCASEVIDEOSHIELD_SCHILD_DATUM', $datum)) : '') . '</span> '
            . '<a class="badge bg-info" href="https://ssk-extensions.de/dokumentation#showcase-video-shield" target="_blank" rel="noopener">'
            . $e(Text::_('PLG_SYSTEM_SHOWCASEVIDEOSHIELD_SCHILD_HILFE')) . '</a></p>';
    }
}
