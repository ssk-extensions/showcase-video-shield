# Showcase Video Shield

Embed YouTube and Vimeo videos in Joomla **without any connection to the video service until the visitor clicks**. Visitors see a real preview image with title and channel – served from your own website. Only the click loads the video.

- Joomla 5.4 and 6.x, PHP 8.1 or newer
- Languages: English, German
- License: GNU GPL v2 or later

## Features

- Shortcodes `{youtube}ID{/youtube}` and `{vimeo}ID{/vimeo}` – full video addresses and YouTube Shorts work too
- Preview image, title and channel are fetched **once by your server** and stored locally – no API key, no account
- **Tile grid:** `{videos columns="3" format="portrait"} … {/videos}` shows several videos side by side, also in portrait format for Shorts; each tile keeps its own two-click protection
- Privacy notice below each preview (detailed, short or off)
- YouTube via youtube-nocookie.com, Vimeo with Do Not Track
- Faster pages: the heavy player scripts load only on play
- Own preview images possible; all colours as CSS variables (e.g. `.svs-video { --svs-accent: #b8860b; }`)

## Why it matters for privacy

A normally embedded video loads content from YouTube or Vimeo as soon as the page opens – the visitor's IP address goes to the provider before they have decided to watch. Under the GDPR this usually requires consent. With Showcase Video Shield everything comes from your own website until the visitor's click. Mention the video services in your privacy policy anyway.

## How the preview images are created

1. When you save an article with a video shortcode, the extension notes the video.
2. Your **server** (not the visitor) fetches the preview image once: for YouTube the best available size, for Vimeo via the official oEmbed interface. Title and channel also come via oEmbed.
3. Image and details are stored in your own folder (default `images/videovorschau`) and served from there.
4. Only a few images per page view, with a short timeout; after a failure the extension waits some days before trying again.
5. Prefer your own image? Put `youtube-<video ID>.jpg` into the folder – it takes priority.

## Installation

Download the package from https://ssk-extensions.de/extensions/showcase-video-shield and install it under *System → Install → Extensions*. The plugin is enabled automatically. New versions are offered under *System → Update → Extensions*.

Terms of use and disclaimer: https://ssk-extensions.de/en/license-and-liability

## Development

- `php ../baukasten/pruefen.php .` – release checks (JED rules and our own rules)
- `php ../baukasten/bauen.php .` – builds `dist/pkg_showcasevideoshield-<version>.zip` plus the update server files

## License and liability

Copyright (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG). Released under the GNU General Public License version 2 or later, see [LICENSE.txt](LICENSE.txt).

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. Downloads from ssk-extensions.de are additionally subject to our [License Agreement and Disclaimer](https://ssk-extensions.de/en/license-and-liability) - see [DISCLAIMER.txt](DISCLAIMER.txt). Please back up your website before installing or updating. Security issues: https://ssk-extensions.de/en/security

Made by **SSK-Extensions** – https://ssk-extensions.de
