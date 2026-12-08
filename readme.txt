=== TSBOI Visibility Engine ===
Contributors: tsboi
Tags: indexnow, bing, seo, indexing, search visibility
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tell IndexNow the moment a page is published, and keep the key file reachable on hosts that will not allow a write to the site root.

== Description ==

When you publish or edit a post, this plugin tells **IndexNow**, which reaches Bing, Yandex, Naver, Seznam and Yep. It does that in one request, ten seconds after you hit publish, so your page is announced instead of waiting to be discovered.

IndexNow verifies you by reading a key file at `https://example.com/{key}.txt`, and it does not mind how that address answers. This plugin writes the key file to the site root when the host allows it, then fetches the URL to confirm it returns the exact key. When the write is not possible it serves the same key through a WordPress route and flushes permalinks, so the address resolves either way. The settings screen shows which route is in use and lets you re-run the check at any time.

**What it does**

* Generates a 32-character IndexNow key once, on activation.
* Writes the key to the site root, verifies the key URL returns it, and falls back to a WordPress route when the site root is not writable.
* Resolves the site root with `get_home_path()`, so the key lands in the directory that actually serves your home URL even when WordPress is installed in a subdirectory.
* Submits a URL when a published item is created or edited, choosing only the post types you tick.
* Batches up to 100 URLs for the manual "submit everything now" button, which is what you want after a migration.
* Keeps a log of the last 20 requests with the literal HTTP status IndexNow returned, so you can see what happened instead of guessing.

**What it does not do, on purpose**

* It does not submit to Google. Google's Indexing API accepts only job postings and livestream pages, so ordinary pages are declared by sitemap in Search Console rather than pushed through that API. The settings screen states this instead of showing a green tick for Google.
* It does not claim your page is indexed. A 200 or 202 from IndexNow means the request was received. It is not an index status, and this plugin will not present it as one.
* It does not phone home. The only outbound request is the submission to IndexNow, described under External services below.

== External services ==

This plugin sends data to one external service.

**IndexNow** - https://www.indexnow.org/ - the open notification service run by Microsoft and used by Bing, Yandex, Naver, Seznam and Yep. It is used to tell participating search engines that a URL has been created or updated.

* **What is sent:** your site's host name, your IndexNow key, the full URL of the key file, and the list of URLs being submitted (up to 100 per request). The request also carries a User-Agent naming the plugin version and your site URL.
* **When it is sent:** once, ten seconds after you publish or edit a post or page of a type you have enabled, and whenever you press the submit button on the settings screen. Nothing is sent when a page is viewed, when an admin screen loads, or on a schedule.
* **Why:** IndexNow needs the host, the key and the key location to confirm the request came from the site owner, and the URL list is the payload it acts on.

Terms of use: https://www.indexnow.org/terms
Privacy policy: https://privacy.microsoft.com/privacystatement

The plugin also requests its own key URL on your site (`https://your-site/{key}.txt`) to confirm the key is readable. That request stays on your own server. The plugin does not contact tsboi.ai, has no account, and sends no telemetry.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the zip from Plugins → Add New → Upload Plugin.
2. Activate it.
3. Open Settings → TSBOI Visibility and confirm the key URL returns your key.
4. Publish or edit a page and watch the log fill in.

== Frequently Asked Questions ==

= Does this get me into Google? =

No. Google's Indexing API only accepts `JobPosting` and `BroadcastEvent` pages. For everything else, submit a sitemap in Search Console and keep the page crawlable.

= What does HTTP 202 mean? =

That the aggregator queued the request and will validate the key afterwards. It is not proof of acceptance. Only Bing returning 200 for the key URL confirms real acceptance.

= My host blocks writes to the site root. Will this work? =

Yes. On activation the plugin tries to write `{key}.txt` to the site root, then fetches it to confirm. If that fails it serves the same key from a WordPress route, flushes permalinks and re-checks. You can re-run that check at any time with the "Re-check the key" button.

= Does it submit on every page view? =

No. It runs once per save, only for published items, only for the post types you choose, and it skips a save that changed nothing.

= Is my data sent anywhere else? =

No. The only outbound request is the submission to `api.indexnow.org`, described under External services.

== Screenshots ==

1. The status screen: key, key location, and whether it is readable.
2. The submission log with literal HTTP codes.

== Changelog ==

= 1.0.1 =
* Activation registers the key rewrite route before flushing permalinks, so the fallback key URL works immediately on hosts where the site root is not writable.
* The key file location is resolved with `get_home_path()` instead of `ABSPATH`, so it lands in the directory that serves the home URL.
* Documented the IndexNow service, the data it receives, and its terms and privacy links.
* Description rewritten to describe what the plugin does rather than compare it with other plugins.

= 1.0.0 =
* First release: key generation, key verification with a rewrite fallback, submit on publish, manual batch submit, request log.
