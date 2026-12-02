<?php

/**
 * Showcase Video Shield - YouTube and Vimeo embeds with two-click privacy.
 *
 * Replaces {youtube}ID{/youtube} and {vimeo}ID{/vimeo} in content. Until the visitor clicks,
 * NO request goes to YouTube or Vimeo. Preview images, titles and channel names are fetched by
 * the SERVER (never by the visitor's browser) and stored locally:
 *   - when an article is saved (new videos get their image right away),
 *   - after a page has been delivered on which an image was missing (the visitor does not wait).
 *
 * Several videos can be shown side by side as tiles:
 *   {videos columns="3" format="portrait"} {youtube}A{/youtube} {youtube}B{/youtube} {/videos}
 *
 * Based on "Schaufenster" 1.6.4, in production on schwertschaukampf.de since 2026.
 *
 * @package    Showcase Video Shield
 * @copyright  (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed WITHOUT ANY WARRANTY.
 */

namespace SskExtensions\Plugin\System\Showcasevideoshield\Extension;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

final class Showcasevideoshield extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    protected $autoloadLanguage = true;

    /** Largest image file we accept (2 MB). */
    private const MAX_FILE = 2097152;

    /** Narrowest image we accept - YouTube's grey placeholder is 120 px wide. */
    private const MIN_WIDTH = 200;

    /** Shortcode pattern for single videos. */
    private const SHORTCODE = '~\{(youtube|vimeo)\}(.*?)\{/\1\}~is';

    /** Shortcode pattern for a tile grid. */
    private const GRID = '~(?:<p[^>]*>\s*)?\{videos(\s[^}]*)?\}(.*?)\{/videos\}(?:\s*</p>)?~is';

    /** Allowed aspect ratios. */
    private const RATIOS = ['16/9', '4/3', '21/9', '1/1', '9/16'];

    private bool $assetsLoaded = false;

    private int $counter = 0;

    /** Videos whose preview image was missing on this page. */
    private array $missing = [];

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepare'   => 'onContentPrepare',
            'onContentAfterSave' => 'onContentAfterSave',
            'onAfterRespond'     => 'onAfterRespond',
        ];
    }

    // ------------------------------------------------------------------
    // Output
    // ------------------------------------------------------------------

    public function onContentPrepare($event): void
    {
        $arguments = \is_object($event) && method_exists($event, 'getArguments') ? $event->getArguments() : [];
        $context   = method_exists($event, 'getContext') ? $event->getContext() : ($arguments['context'] ?? ($arguments[0] ?? ''));
        $item      = method_exists($event, 'getItem') ? $event->getItem() : ($arguments['subject'] ?? ($arguments[1] ?? null));

        if (!$this->getApplication()->isClient('site') || $context === 'com_finder.indexer') {
            return;
        }

        if (!\is_object($item) || !isset($item->text) || !\is_string($item->text) || $item->text === '') {
            return;
        }

        if (stripos($item->text, '{youtube') === false && stripos($item->text, '{vimeo') === false) {
            return;
        }

        // 1. Tile grids first, so their videos get the grid format.
        if (stripos($item->text, '{videos') !== false) {
            $item->text = preg_replace_callback(self::GRID, fn (array $m): string => $this->buildGrid($m[1] ?? '', $m[2]), $item->text);
        }

        // 2. Remaining single videos.
        $item->text = preg_replace_callback(
            self::SHORTCODE,
            fn (array $m): string => $this->buildPlaceholder(strtolower($m[1]), $m[2]),
            $item->text
        );
    }

    /**
     * Builds a tile grid from {videos columns="3" format="portrait"} ... {/videos}.
     */
    private function buildGrid(string $attributes, string $inner): string
    {
        preg_match_all('~(\w+)\s*=\s*["\']?([\w-]+)["\']?~', $attributes, $found, PREG_SET_ORDER);
        $options = [];

        foreach ($found as $f) {
            $options[strtolower($f[1])] = strtolower($f[2]);
        }

        $columns = (int) ($options['columns'] ?? $options['spalten'] ?? $this->params->get('grid_columns', 3));
        $columns = max(1, min(6, $columns));
        $format  = $options['format'] ?? (string) $this->params->get('grid_format', 'landscape');
        $ratio   = match ($format) {
            'portrait', 'hoch', 'hochformat' => '9/16',
            'square', 'quadrat'               => '1/1',
            default                           => null,
        };

        preg_match_all(self::SHORTCODE, $inner, $videos, PREG_SET_ORDER);

        if (!$videos) {
            return '';
        }

        $tiles = '';

        foreach ($videos as $v) {
            $tiles .= '<div class="svs-grid-item">' . $this->buildPlaceholder(strtolower($v[1]), $v[2], $ratio, true) . '</div>';
        }

        $this->loadAssets();

        return '<div class="svs-grid' . ($ratio === '9/16' ? ' svs-grid-portrait' : '') . '" style="--svs-columns:' . $columns . '">' . $tiles . '</div>';
    }

    /**
     * Builds the HTML block for one shortcode.
     */
    private function buildPlaceholder(string $provider, string $raw, ?string $ratio = null, bool $inGrid = false): string
    {
        $id = $this->extractId($provider, $raw);

        if ($id === null) {
            return '<p class="svs-error">' . Text::_('PLG_SYSTEM_SHOWCASEVIDEOSHIELD_UNKNOWN') . '</p>';
        }

        $this->loadAssets();
        $this->counter++;

        $url      = $this->buildEmbedUrl($provider, $id);
        $name     = $provider === 'youtube' ? 'YouTube' : 'Vimeo';
        $safeUrl  = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $style    = $this->buildDimensions($ratio, $inGrid);

        // Without two-click protection: embed immediately (via the cookie-free address if set).
        if (!$this->params->get('two_click', 1)) {
            return '<div class="svs-video svs-open svs-' . $provider . '" style="' . $style . '">'
                . '<div class="svs-stage"><iframe src="' . $safeUrl . '"'
                . ' title="' . $safeName . '" loading="lazy" allowfullscreen'
                . ' referrerpolicy="strict-origin-when-cross-origin"'
                . ' allow="fullscreen; encrypted-media; picture-in-picture"></iframe></div></div>';
        }

        $showTitle = (bool) $this->params->get('show_title', 1);
        $preview   = $this->findPreview($provider, $id);
        $details   = $showTitle ? $this->readDetails($provider, $id) : null;
        $image     = '';

        if ($preview !== null) {
            $alt   = $details !== null
                ? Text::sprintf('PLG_SYSTEM_SHOWCASEVIDEOSHIELD_ALT_TITLE', $details['title'])
                : Text::sprintf('PLG_SYSTEM_SHOWCASEVIDEOSHIELD_ALT_PROVIDER', $name);
            $image = '<img class="svs-image" src="' . htmlspecialchars($preview, ENT_QUOTES, 'UTF-8')
                . '" alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '" loading="lazy" decoding="async">';
        } elseif (!$this->markerFresh('.missing-', $provider, $id)) {
            $this->remember($provider, $id);
        }

        // Image present but title missing (e.g. after switching the option on): fetch later.
        if ($preview !== null && $showTitle && $details === null && !$this->markerFresh('.notitle-', $provider, $id)) {
            $this->remember($provider, $id);
        }

        $heading = Text::sprintf('PLG_SYSTEM_SHOWCASEVIDEOSHIELD_PLAY', $safeName);
        $channel = '';

        if ($details !== null) {
            $heading = htmlspecialchars($details['title'], ENT_QUOTES, 'UTF-8');

            if ($details['author'] !== '') {
                $channel = '<span class="svs-channel">' . htmlspecialchars($details['author'], ENT_QUOTES, 'UTF-8') . ' &middot; ' . $safeName . '</span>';
            }
        }

        // Image with play symbol on top, title/channel/notice on their own bar below
        // (text on top of an image is unreadable depending on the picture).
        return '<div class="svs-video svs-' . $provider . '" style="' . $style . '">'
            . '<button type="button" class="svs-button" id="svs-' . $this->counter . '"'
            . ' data-svs-url="' . $safeUrl . '" data-svs-name="' . $safeName . '">'
            . '<span class="svs-image-area">' . $image . '<span class="svs-play" aria-hidden="true"></span></span>'
            . '<span class="svs-bar"><span class="svs-title">' . $heading . '</span>' . $channel . $this->buildNotice($safeName) . '</span>'
            . '</button></div>';
    }

    /**
     * The sentence that tells the visitor BEFORE the click what will happen.
     */
    private function buildNotice(string $safeName): string
    {
        $kind = (string) $this->params->get('notice', 'long');

        if ($kind === 'off') {
            return '';
        }

        $key = $kind === 'short' ? 'PLG_SYSTEM_SHOWCASEVIDEOSHIELD_NOTICE_SHORT' : 'PLG_SYSTEM_SHOWCASEVIDEOSHIELD_NOTICE';

        return '<span class="svs-notice">' . Text::sprintf($key, $safeName) . '</span>';
    }

    /**
     * Extracts the video ID - from a bare ID, a full URL or "ID|width|height" (AllVideos style).
     */
    private function extractId(string $provider, string $raw): ?string
    {
        $parts = explode('|', strip_tags($raw));
        $value = trim(html_entity_decode($parts[0], ENT_QUOTES, 'UTF-8'));

        if ($value === '') {
            return null;
        }

        if ($provider === 'youtube') {
            if (preg_match('~(?:v=|youtu\.be/|/embed/|/shorts/|/live/)([A-Za-z0-9_-]{6,32})~', $value, $t)) {
                return $t[1];
            }

            return preg_match('~^[A-Za-z0-9_-]{6,32}$~', $value) === 1 ? $value : null;
        }

        if (preg_match('~vimeo\.com/(?:video/)?(\d{4,15})~', $value, $t)) {
            return $t[1];
        }

        return preg_match('~^\d{4,15}$~', $value) === 1 ? $value : null;
    }

    private function buildEmbedUrl(string $provider, string $id): string
    {
        $muted = (bool) $this->params->get('muted', 0);

        if ($provider === 'youtube') {
            $host  = $this->params->get('nocookie', 1) ? 'www.youtube-nocookie.com' : 'www.youtube.com';
            $query = ['rel=0', 'autoplay=1', 'controls=' . ($this->params->get('controls', 1) ? 1 : 0)];

            if ($muted) {
                $query[] = 'mute=1';
            }

            return 'https://' . $host . '/embed/' . $id . '?' . implode('&', $query);
        }

        $query = ['autoplay=1', 'dnt=1'];

        if (!$this->params->get('controls', 1)) {
            $query[] = 'controls=0';
        }

        if ($muted) {
            $query[] = 'muted=1';
        }

        return 'https://player.vimeo.com/video/' . $id . '?' . implode('&', $query);
    }

    /**
     * Maximum width and aspect ratio as CSS for the outer box. In a grid the tile fills its column.
     */
    private function buildDimensions(?string $ratio, bool $inGrid): string
    {
        if ($inGrid) {
            $width = '100%';
        } else {
            $setting = trim((string) $this->params->get('max_width', '100%'));

            if (preg_match('~^(\d{1,4})\s*%$~', $setting, $t)) {
                $width = min(100, max(10, (int) $t[1])) . '%';
            } elseif (preg_match('~^(\d{1,4})\s*(?:px)?$~', $setting, $t)) {
                $width = min(1920, max(240, (int) $t[1])) . 'px';
            } else {
                $width = '720px';
            }
        }

        $ratio ??= (string) $this->params->get('ratio', '16/9');
        $ratio   = \in_array($ratio, self::RATIOS, true) ? $ratio : '16/9';

        return 'max-width:' . $width . ';--svs-ratio:' . $ratio;
    }

    // ------------------------------------------------------------------
    // Preview images
    // ------------------------------------------------------------------

    /** Web address of a locally stored preview image - or null. */
    private function findPreview(string $provider, string $id): ?string
    {
        $folder = $this->folder();

        if ($folder === null) {
            return null;
        }

        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $file = $folder . '/' . $provider . '-' . $id . '.' . $ext;

            if (is_file(JPATH_ROOT . '/' . $file)) {
                return Uri::root(true) . '/' . $file;
            }
        }

        return null;
    }

    /** Preview folder as a relative path - or null if the setting is unusable. Never outside the site root. */
    private function folder(): ?string
    {
        $folder = trim((string) $this->params->get('preview_folder', 'images/videovorschau'), '/');

        if ($folder === '' || str_contains($folder, '..') || str_contains($folder, ':') || str_contains($folder, '\\')) {
            return null;
        }

        return $folder;
    }

    private function remember(string $provider, string $id): void
    {
        if ($this->params->get('fetch_previews', 1)) {
            $this->missing[$provider . '-' . $id] ??= [$provider, $id];
        }
    }

    /**
     * When an article is saved: fetch images for its videos right away.
     */
    public function onContentAfterSave($event): void
    {
        if (!$this->params->get('fetch_previews', 1)) {
            return;
        }

        $arguments = \is_object($event) && method_exists($event, 'getArguments') ? $event->getArguments() : [];
        $item      = $arguments['subject'] ?? ($arguments[1] ?? null);

        if (!\is_object($item)) {
            return;
        }

        $text = '';

        foreach (['introtext', 'fulltext', 'articletext'] as $field) {
            if (isset($item->$field) && \is_string($item->$field)) {
                $text .= ' ' . $item->$field;
            }
        }

        if ($text === '' || (stripos($text, '{youtube') === false && stripos($text, '{vimeo') === false)) {
            return;
        }

        preg_match_all(self::SHORTCODE, $text, $found, PREG_SET_ORDER);

        foreach ($found as $f) {
            $provider = strtolower($f[1]);
            $id       = $this->extractId($provider, $f[2]);

            if ($id !== null) {
                $this->fetch($provider, $id);
            }
        }
    }

    /**
     * After the page has been delivered: fetch missing images. The visitor already has the page.
     */
    public function onAfterRespond(): void
    {
        if (!$this->params->get('fetch_previews', 1)) {
            return;
        }

        $limit = max(1, min(20, (int) $this->params->get('per_request', 3)));
        $done  = 0;

        foreach ($this->missing as [$provider, $id]) {
            if ($done >= $limit) {
                break;
            }

            $this->fetch($provider, $id);
            $done++;
        }

        $this->missing = [];

        if ($done < $limit && $this->params->get('catch_up', 0)) {
            $this->catchUp($limit - $done);
        }
    }

    /**
     * Works through existing articles: finds videos without a preview image and fetches some.
     * Meant as a one-off help after installation; switch it off again when everything is there.
     */
    private function catchUp(int $howMany): void
    {
        $texts = $this->articleTexts();

        if ($texts === '') {
            return;
        }

        preg_match_all(self::SHORTCODE, $texts, $found, PREG_SET_ORDER);
        $seen = [];

        foreach ($found as $f) {
            if ($howMany <= 0) {
                return;
            }

            $provider = strtolower($f[1]);
            $id       = $this->extractId($provider, $f[2]);

            if ($id === null || isset($seen[$provider . '-' . $id])) {
                continue;
            }

            $seen[$provider . '-' . $id] = true;

            // Only if something is missing AND the last failure is long enough ago - otherwise the same
            // hopeless videos would use up the budget on every request and block everything behind them.
            $imageMissing = $this->findPreview($provider, $id) === null && !$this->markerFresh('.missing-', $provider, $id);
            $titleMissing = $this->params->get('show_title', 1)
                && $this->readDetails($provider, $id) === null
                && !$this->markerFresh('.notitle-', $provider, $id);

            if ($imageMissing || $titleMissing) {
                $this->fetch($provider, $id);
                $howMany--;
            }
        }
    }

    /** Text of all published articles in published categories that contain a shortcode. */
    private function articleTexts(): string
    {
        try {
            $db    = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select($db->quoteName(['c.introtext', 'c.fulltext']))
                ->from($db->quoteName('#__content', 'c'))
                ->join('INNER', $db->quoteName('#__categories', 'k') . ' ON ' . $db->quoteName('k.id') . ' = ' . $db->quoteName('c.catid'))
                ->where($db->quoteName('c.state') . ' = 1')
                ->where($db->quoteName('k.published') . ' = 1')
                ->where(
                    '(' . $db->quoteName('c.introtext') . ' LIKE ' . $db->quote('%{youtube%')
                    . ' OR ' . $db->quoteName('c.fulltext') . ' LIKE ' . $db->quote('%{youtube%')
                    . ' OR ' . $db->quoteName('c.introtext') . ' LIKE ' . $db->quote('%{vimeo%')
                    . ' OR ' . $db->quoteName('c.fulltext') . ' LIKE ' . $db->quote('%{vimeo%') . ')'
                );
            $rows = $db->setQuery($query)->loadRowList();
        } catch (\Throwable $e) {
            return '';
        }

        $text = '';

        foreach ((array) $rows as $row) {
            $text .= ' ' . implode(' ', (array) $row);
        }

        return $text;
    }

    /** Fetches whatever is still missing for a video - image and title independently. */
    private function fetch(string $provider, string $id): void
    {
        if ($this->findPreview($provider, $id) === null && !$this->markerFresh('.missing-', $provider, $id)) {
            $this->fetchImage($provider, $id);
        }

        if ($this->params->get('show_title', 1) && $this->readDetails($provider, $id) === null && !$this->markerFresh('.notitle-', $provider, $id)) {
            $this->fetchDetails($provider, $id);
        }
    }

    /** Downloads a preview image from the provider and stores it locally. */
    private function fetchImage(string $provider, string $id): bool
    {
        $folder = $this->folder();

        if ($folder === null) {
            return false;
        }

        $dir    = JPATH_ROOT . '/' . $folder;
        $target = $dir . '/' . $provider . '-' . $id . '.jpg';
        $marker = $dir . '/.missing-' . $provider . '-' . $id;

        if (is_file($target)) {
            return true;
        }

        if ($this->markerFresh('.missing-', $provider, $id)) {
            return false;
        }

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }

        foreach ($this->imageUrls($provider, $id) as $url) {
            $data = $this->download($url);

            if ($data !== null && $this->isUsableImage($data)) {
                if (@file_put_contents($target, $data) !== false) {
                    @unlink($marker);

                    return true;
                }

                return false;
            }
        }

        @file_put_contents($marker, (string) time());

        return false;
    }

    /** Preview image addresses, best resolution first. YouTube does not offer every size for every video. */
    private function imageUrls(string $provider, string $id): array
    {
        if ($provider === 'youtube') {
            return array_map(
                static fn (string $size): string => 'https://i.ytimg.com/vi/' . $id . '/' . $size . '.jpg',
                ['maxresdefault', 'hq720', 'sddefault', 'hqdefault']
            );
        }

        $answer = $this->download($this->oembedUrl('vimeo', $id));
        $data   = $answer === null ? null : json_decode($answer, true);
        $image  = \is_array($data) ? ($data['thumbnail_url'] ?? '') : '';

        return \is_string($image) && str_starts_with($image, 'https://') ? [$image] : [];
    }

    private function download(string $url): ?string
    {
        $timeout = max(2, min(30, (int) $this->params->get('timeout', 6)));

        try {
            $response = HttpFactory::getHttp()->get($url, [], $timeout);
        } catch (\Throwable $e) {
            return null;
        }

        if ((int) $response->getStatusCode() !== 200) {
            return null;
        }

        $body = (string) $response->getBody();

        return ($body === '' || \strlen($body) > self::MAX_FILE) ? null : $body;
    }

    /** Checks that a real image arrived - and not YouTube's 120 px grey placeholder. */
    private function isUsableImage(string $data): bool
    {
        $size = @getimagesizefromstring($data);

        return $size !== false
            && $size[0] >= self::MIN_WIDTH
            && \in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true);
    }

    // ------------------------------------------------------------------
    // Title and channel
    // ------------------------------------------------------------------

    /** Reads title and channel from the local file - or null. */
    private function readDetails(string $provider, string $id): ?array
    {
        $folder = $this->folder();

        if ($folder === null) {
            return null;
        }

        $file = JPATH_ROOT . '/' . $folder . '/' . $provider . '-' . $id . '.json';

        if (!is_file($file)) {
            return null;
        }

        $data = json_decode((string) @file_get_contents($file), true);

        // "titel"/"autor": files written by the predecessor "Schaufenster" are accepted as well.
        $title  = \is_array($data) ? (string) ($data['title'] ?? $data['titel'] ?? '') : '';
        $author = \is_array($data) ? (string) ($data['author'] ?? $data['autor'] ?? '') : '';

        return $title === '' ? null : ['title' => $title, 'author' => $author];
    }

    /** Fetches title and channel via the provider's oEmbed interface - again by the SERVER. */
    private function fetchDetails(string $provider, string $id): void
    {
        $folder = $this->folder();

        if ($folder === null) {
            return;
        }

        $file   = JPATH_ROOT . '/' . $folder . '/' . $provider . '-' . $id . '.json';
        $marker = JPATH_ROOT . '/' . $folder . '/.notitle-' . $provider . '-' . $id;

        if (is_file($file) || $this->markerFresh('.notitle-', $provider, $id)) {
            return;
        }

        if (!is_dir(\dirname($file))) {
            @mkdir(\dirname($file), 0755, true);
        }

        $answer = $this->download($this->oembedUrl($provider, $id));
        $data   = $answer === null ? null : json_decode($answer, true);

        if (!\is_array($data) || trim((string) ($data['title'] ?? '')) === '') {
            @file_put_contents($marker, (string) time());

            return;
        }

        $content = json_encode(
            [
                'title'  => mb_substr(trim((string) $data['title']), 0, 300),
                'author' => mb_substr(trim((string) ($data['author_name'] ?? '')), 0, 160),
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($content !== false && @file_put_contents($file, $content) !== false) {
            @unlink($marker);
        }
    }

    private function oembedUrl(string $provider, string $id): string
    {
        if ($provider === 'youtube') {
            return 'https://www.youtube.com/oembed?url=' . rawurlencode('https://www.youtube.com/watch?v=' . $id) . '&format=json';
        }

        return 'https://vimeo.com/api/oembed.json?url=' . rawurlencode('https://vimeo.com/' . $id);
    }

    /**
     * Is there a still-fresh failure marker for this video? '.missing-' for the image,
     * '.notitle-' for title and channel. A fresh marker means: do not ask the provider again yet.
     */
    private function markerFresh(string $prefix, string $provider, string $id): bool
    {
        $folder = $this->folder();

        if ($folder === null) {
            return true;
        }

        $marker = JPATH_ROOT . '/' . $folder . '/' . $prefix . $provider . '-' . $id;

        if (!is_file($marker)) {
            return false;
        }

        $wait = max(1, min(90, (int) $this->params->get('retry_days', 7))) * 86400;

        return (time() - (int) filemtime($marker)) < $wait;
    }

    private function loadAssets(): void
    {
        if ($this->assetsLoaded) {
            return;
        }

        $this->assetsLoaded = true;

        HTMLHelper::_('stylesheet', 'plg_system_showcasevideoshield/showcase.css', ['relative' => true, 'version' => 'auto']);

        if ($this->params->get('two_click', 1)) {
            HTMLHelper::_('script', 'plg_system_showcasevideoshield/showcase.js', ['relative' => true, 'version' => 'auto'], ['defer' => true]);
        }
    }
}
