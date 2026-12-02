# Changelog

All notable changes to Showcase Video Shield are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versions follow [Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-02

First public release, based on the plugin "Schaufenster" 1.6.4 that has been running on schwertschaukampf.de since 2026.

### Added
- Shortcodes {youtube}ID{/youtube} and {vimeo}ID{/vimeo}; full video addresses and YouTube Shorts are recognised as well.
- Two-click protection: a preview is shown, the video is loaded only after the visitor's click.
- Preview image, title and channel are fetched once by the server (YouTube thumbnail, oEmbed for title, channel and Vimeo image) and stored locally - no API key needed.
- Tile grid: several videos side by side with {videos columns="3" format="portrait"} ... {/videos}, each tile with its own two-click protection; formats landscape, portrait (9:16, Shorts) and square.
- New aspect ratio 9:16 for single videos.
- Privacy notice below each preview (detailed, short or off).
- YouTube via youtube-nocookie.com, Vimeo with Do Not Track; options for player controls and starting muted.
- Custom preview images per video; gentle fetching (limit per page view, timeout, waiting time after failures, optional catch-up for existing articles).
- Language files en-GB and de-DE; all colours as CSS variables.

### Changed
- Compared with Schaufenster: neutral names and CSS classes (svs-), English option keys, real umlauts in German texts, translated alt texts, corrected help texts.
