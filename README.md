<img src="includes/images/srfr-logo-light.svg#gh-light-mode-only" alt="Simple RSS Feed Reader" width="427" height="128" />
<img src="includes/images/srfr-logo-dark.svg#gh-dark-mode-only" alt="Simple RSS Feed Reader" width="427" height="128" />

Simple RSS Feed Reader
======================

Adding RSS/Atom syndicated content inside your Joomla website is now super-easy and simple with the "Simple RSS Feed Reader" module from JoomlaWorks. All you have to do is add a few feeds to the module parameters, publish the module in some position and that's it!
You can even publish multiple feeds at the same time (meaning in the same module instance) and have them display combined!

The "Simple RSS Feed Reader" module is based on the same feed parsing engine that powers JoomlaReader.com, the most popular Joomla news aggregator in the Joomla Community.

Feeds are stored in your site's Joomla cache (whichever cache handler your site uses: files, APCu, Memcached, Redis etc.) and refreshed at the interval you set in the module's parameters. This is independent of Joomla's own cache time, as you may need to have your site refreshed every 5 minutes, but have the feeds the module retrieves stored longer than 5 minutes. If a feed is temporarily unreachable, the last good copy keeps showing.


## NOTABLE FEATURES
- one input box for feeds enables you to add unlimited feeds per module instance
- combine multiple feeds into one output list, ordered by date (newest or oldest first), randomly, or exactly as the feeds give them
- supports RSS 2.0, RSS 1.0 (RDF) and Atom feeds
- show each item's categories (with WordPress feeds, these include the post's tags)
- all feeds of a module are fetched in parallel, with a timeout you control
- show or hide the first image of each feed item - the image is picked from Media RSS, enclosures or the item's content (lazy-loaded images included)
- image handling options:
  - hide all images
  - show the original image, resized with HTML
  - **resize locally to WebP** (new in v5.0): thumbnails are created on your server with ImageMagick, GraphicsMagick or GD (whichever is available), from JPEG, PNG, GIF, WebP, AVIF and HEIC sources (AVIF/HEIC where the image library supports them), and stored in `/media/jw_srfr/cache/thumbnails/`
  - resize using the remote [wsrv.nl](https://wsrv.nl) image service
- optional second, smaller thumbnail for mobile screens, served with `srcset`
- "Warm up cache" and "Clear cache" buttons in the module's settings, per module instance
- unused thumbnails are deleted automatically after a number of days you set
- additional content options include pre-text, post-text and a custom link option at the bottom of the feeds block
- MVC templating is standard - the module comes pre-packed with 3 sub-templates that will fit most sites - they also serve as a great starting point if you want to create your own
- in version 3.8.0 we added a special 3rd template that allows for rendering any YouTube Playlist's feed as a list of videos (requires the use of the AllVideos plugin - also free)
- while working on a new site template, you can preview the module with that template's overrides by adding `?template=TEMPLATE_NAME` to the page URL


## GETTING STARTED
After you install the module, add one or more feed sources in the related box under "Fetch Options" and simply adjust the "Feed Content Options" in the module parameters. Then publish into some module position. Optionally, save the module and press "Warm up cache" before you publish it, so the first visitors get all thumbnails ready.


## STYLING
The module comes with 3 sub-templates, which should be sufficient for most websites. If you want more control, you can simply override both the generated HTML and CSS, using MVC template overrides within your Joomla template. Or you can create new folders inside your template's /html/mod_jw_srfr/ folder and just select the new ones in the module's parameters.

The compact template is inspired by [https://joomlareader.com](https://joomlareader.com).


## DEMO
Demo for "default" sub-template: [https://demo.joomlaworks.net](https://demo.joomlaworks.net) (right column) or [https://demo2.joomlaworks.net](https://demo2.joomlaworks.net) (right column)


## COMPATIBILITY
"Simple RSS Feed Reader" is fully compatible with Joomla versions 1.5, 2.5, 3.x (including Joomla 3.x UTD), 4.x, 5.x & 6.x on servers running PHP 5.6 to 8.x.


## LICENSE
"Simple RSS Feed Reader" is a Joomla module developed by JoomlaWorks, released under the GNU General Public License.


## LEARN MORE
Visit the "Simple RSS Feed Reader" product page at: [https://www.joomlaworks.net/extensions/free/simple-rss-feed-reader](https://www.joomlaworks.net/extensions/free/simple-rss-feed-reader)
