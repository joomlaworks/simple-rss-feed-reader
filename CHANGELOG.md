## CHANGELOG

### v5.0 - released December 2026
- Compatible with Joomla 1.5, 2.5, 3.x (incl. 3.x UTD), 4, 5 & 6 and PHP 5.6 to 8.x, from one codebase (no deprecation notices on PHP 8.x)
- Feeds are now stored in the Joomla cache (any cache handler: files, APCu, Memcached, Redis...), separately for each module, with their own refresh interval
- If a feed cannot be reached, the last good copy keeps showing (and the feed is retried every few minutes instead of on every page view)
- Feeds are fetched in parallel; the "Feed timeout" setting is now actually applied; redirects are followed
- New image option: resize the first image locally to WebP, using ImageMagick, GraphicsMagick or GD (default for new modules); JPEG, PNG, GIF, WebP, AVIF & HEIC sources supported (AVIF/HEIC where the image library supports them)
- New optional mobile thumbnail size, served with `srcset`/`sizes`; images now have `width`/`height` and lazy loading
- Images are also picked from Media RSS, enclosures and lazy-loaded `<img>` tags, and no longer need a file extension in their URL
- The wsrv.nl option now uses wsrv.nl directly and requests WebP
- New "Warm up cache" and "Clear cache" buttons in the module settings
- Show/Hide and Yes/No settings are shown as compact pill toggles, the same on Joomla 1.5 to 6 (stored values are unchanged)
- Feed item categories can now be shown (new settings: show/hide and a maximum per item). WordPress feeds list both a post's categories and its tags; Atom categories and RSS 1.0 `dc:subject` are read too. Shown by default for new modules, hidden on existing ones until switched on
- Atom entries with XHTML content keep their formatting; an RSS `<guid>` is used as the item link only when it's a permalink URL
- Unused thumbnails are deleted automatically after a number of days (new setting), as are the thumbnail folders of modules that are no longer displayed (e.g. deleted ones)
- JSON Feed (1.0 and 1.1) supported
- RSS 1.0 (RDF) feeds supported; better Atom support (published date, entries without links)
- YouTube channel feeds (and other Media RSS feeds) now show video descriptions and titles from `media:description`/`media:title` when the feed has nothing else
- Podcast (iTunes) feeds: episode or show artwork, author and summary/subtitle are used when an item has no image, author or description of its own
- Feeds with a byte order mark or a non-UTF-8 encoding (e.g. ISO-8859-7) are parsed correctly
- Feeds whose root tag declares the same namespace (or any attribute) twice are now read instead of rejected as broken XML; this happens on WordPress sites where two plugins add the same namespace (e.g. `xmlns:media`)
- Items with the same date from different feeds no longer replace each other; undated items are listed last
- Security: all feed content is escaped or filtered before output (titles, links, descriptions, image URLs); only http(s) links are allowed. This also protects existing template overrides
- Security: SSL certificate checks are no longer disabled for the whole page; a feed is retried without verification only if its certificate check fails
- Date format now uses PHP's date() syntax (strftime() is deprecated in PHP 8.1); existing strftime-style formats keep working
- Dates are now shown in the site/user timezone with translated month names (on sites where the server's timezone differs from Joomla's, displayed times will change)
- Security: image addresses taken from feeds are never fetched from private, loopback or reserved networks (checked on every redirect); such images are shown with their original URL instead
- Feed errors are never shown to visitors (they are logged, and shown to Super Users when debugging is on)
- Dates are now marked up with the `<time>` element and a machine-readable `datetime` attribute (CSS: `.srfrFeedItemDate` is now a `<time>`, not a `<span>`); items without a date no longer print an empty date
- Fixed: odd/even row classes were swapped
- New option to add rel="noopener noreferrer" to links opening in a new window (off by default)
- New "Video_Showcase" sub-template: the latest video in a large player with the other videos listed next to it (like a video channel page), in a light colour scheme. It shows titles and dates only (no descriptions, categories or "read more" links), so the player and the list stay balanced. YouTube and Vimeo links play in place (the player loads only when a video is played, from youtube-nocookie.com / with Vimeo's "do not track"); picking a video from the list plays it in the player. "Subscribe" button for YouTube channel feeds. Vanilla JS, CSS Grid/Flexbox with container queries (it adapts to the width of its module position), Bootstrap Icons; neutral colours (white play buttons, dark dates) that templates can change with CSS custom properties: `--srfr-video-bg`, `--srfr-video-text`, `--srfr-video-muted`, `--srfr-video-line`, `--srfr-video-play-bg`, `--srfr-video-play-icon`, `--srfr-video-play-shadow`, `--srfr-video-date`, `--srfr-video-radius`, `--srfr-video-gap`, `--srfr-video-mono` (e.g. `.srfrVideoShowcase {--srfr-video-date: #0d6efd;}`)
- YouTube thumbnails use the video's maximum resolution image (maxresdefault.jpg); when a video doesn't have one, the feed's own thumbnail is used instead (local WebP thumbnails and wsrv.nl fall back automatically; with the HTML image option the module checks once whether the image exists, as YouTube answers a missing one with a grey placeholder)
- YouTube playlist feeds link to their channel (Atom feeds without a web link use their author's URL)
- Translated into 50 languages: Albanian, Arabic, Belarusian, Bengali, Bosnian, Bulgarian, Chinese (Simplified), Croatian, Czech, Danish, Dutch, Estonian, Finnish, French, German, Greek, Hausa, Hindi, Hungarian, Icelandic, Indonesian, Irish, Italian, Japanese, Korean, Latvian, Lithuanian, Macedonian, Maltese, Marathi, Montenegrin, Norwegian (Bokmål), Persian, Polish, Portuguese, Romanian, Russian, Serbian (Cyrillic), Slovak, Slovenian, Spanish, Swahili, Swedish, Tamil, Telugu, Thai, Turkish, Ukrainian, Urdu and Vietnamese (installed for the languages a site has)
- New logo
- Removed: redir.php, the `DS` constant

Notes for template overrides: all display variables (`$output`, `$feedTitle`, `$feedItemTitle`, `$feedItemDate`, `$feedItemDescription`, `$feedItemReadMore`, `$feedsBlock*`, `$moduleclass_sfx`, `$document`) and item properties from v4 are still available. Item values are now already escaped for HTML, so overrides no longer need `htmlspecialchars_decode()` on descriptions (it's harmless, but no longer useful). New item properties: `feedImageSrcset`, `feedImageSizes`, `feedImageWidth`, `feedImageHeight`, `itemTimestamp`, `itemAuthor`, `itemCategories` (array of escaped names); new layout variables `$feedItemCategories` and `$feedLinkRel` (an empty string, or ` rel="noopener noreferrer"` when the option is on).

### v4.0 - released June 4th, 2024
- Allow parsing WEBP image files
- Switch to cURL as primary method of feed fetching
- Allow overriding sub-template when working on a dev template in Joomla
- Add order option for feed items (date desc, date asc, none, random)
- Bypass SSL validation when using file_get_contents to fetch a feed
- Add cachemode field in XML params (improves caching in J3)
- Properly handle content collisions in the created feed index
