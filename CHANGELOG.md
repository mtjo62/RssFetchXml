# Changelog

All notable changes to RssFetchXml. Dates are omitted; versions follow the headers in each file.

## [2.2.0] PHP class

> **Status:** Run and tested with PHP 8.3 (cURL) against local test feeds: RSS and Atom, feeds whose site link is their own feed address, long titles, a non-feed document, a missing feed, a site that's down, and an item with a script in its title and a `javascript:` link. The endpoint and `rss_fetch.js` were tested in a browser. This is also the first time the 2.0.0 and 2.1.0 code has been run: conditional requests (`304 Not Modified`), the stale-copy fallback and the endpoint's status codes all work as described below.

### Added

- **Per-feed name and site link.** A feed entry can now be an array with `url`, `title` and `link`:
  `"scm" => ["url" => "https://savingcountrymusic.com/feed/", "title" => "Saving Country Music", "link" => "https://savingcountrymusic.com/"]`.
  `title` and `link` win over the feed's XML. Both are optional, and a non-http `link` is ignored.
- **`title_max`** config key (default `0`, off; the shipped config uses `40`). Longer feed names are shortened with "…". The full name stays in the link's `title` attribute (shown on hover) and in the scroll region's `aria-label`, so screen readers still hear all of it.

### Changed

- **Header link fallback.** When a feed has no `link` in the config, a site link that is really the feed's own address (or looks like a feed URL, e.g. `/feed/`, `/rss`, `index.xml`, `atom.xml`) is replaced with the home page of the host the feed is served from. Missing or non-http links get the same fallback instead of `#`.
- If a feed has no title at all, the header shows the site's host name instead of the full URL.
- The default `user_agent` in the config is `RssFetchXml/2.2`.

### Unchanged

- The short form `"id" => "https://…/feed/"` still works, so existing configs need no edits.
- Output markup and class names, the endpoint, `rss_fetch.js`, `rss.css` and `feed-block.html`.

## [2.1.0] PHP class

> **Status:** Like 2.0.0, this change was written without a PHP interpreter and has **not been run**. Test before deploying.

### Added

- **Conditional requests.** The `ETag` and `Last-Modified` headers from each successful response are stored next to the cached feed. When the cache has expired, they are sent back as `If-None-Match` and `If-Modified-Since`. A feed that hasn't changed answers `304 Not Modified` with no body, which saves bandwidth for the feed host and counts less against rate limits.
- On a `304`, the cached file is kept and its modified time is refreshed (`touch`), so the freshness window restarts without rewriting the file.
- Validators are sent only when there is a usable cached copy to fall back on. A `304` with no usable cache is treated as a failed fetch.

### Changed

- **Cache folder layout.** Each feed now has two files: `<hash>.xml` (the feed) and `<hash>.json` (its validators). The `.json` file is removed if a new response carries no validators, so old ones are never sent with a different document.
- Cache writes go through a shared atomic helper (temp file, then rename). The feed body is written first; validators are written only if that succeeds.
- Header values taken from a remote server are stripped of control characters and capped at 255 characters before being stored or sent back.
- Both fetch paths (cURL and stream fallback) now return the status and headers of the final response after redirects, and the same code interprets them.
- The stale cache is parsed before any network request, so a corrupt cache file is treated as "no cache" instead of causing a pointless conditional request.

### Unchanged

- The config file, endpoint, JavaScript, CSS, and HTML. No edits are needed on the page.
- Behaviour when a refresh fails: the old cached copy is served if one exists.

### Notes

- Existing `.xml` cache files from 2.0.0 keep working. They have no validators, so the first refresh after upgrading is a normal full request, after which the `.json` file appears.
- Sites that send no `ETag` or `Last-Modified` simply get a normal full request each time the cache expires.

## [2.0.0] PHP class / [2.1] JavaScript

> **Status:** The PHP in this release was written without access to a PHP interpreter and has **not been run**. Only the JavaScript was syntax-checked. Test before deploying.

### Breaking changes

- **Feeds are referenced by ID, not URL.** `data-rss="https://..."` becomes `data-rss="tdpri"`, and the URL lives in the `feeds` array in `rss_config.php`.
- **Query parameter renamed** from `file` to `feed`.
- **Response format changed.** The endpoint now returns a JSON object (`{"html": "..."}` on success, `{"error": "..."}` on failure) instead of a bare JSON string, and uses real HTTP status codes (`400` missing feed, `404` unknown feed, `502` fetch/parse failure).
- **Constructor takes the config array** (`new RssFetchXml($config)`) instead of reading the global `$rss_config`.
- **Class split from endpoint.** The class is in `RssFetchXml.php`; the request handling is in `rss_request.php`. Including the class file no longer runs any code.
- **New config keys:** `timeout`, `max_bytes`, `user_agent`, `feeds`. Existing keys (`cache_dir`, `cache_expire`, `rss_max`, `rss_error`) are unchanged.

### Security

- Visitors can no longer supply URLs, which removes the server-side request forgery risk in the open `?file=` parameter.
- Only `http` and `https` are accepted, for feed URLs, redirects, and (cURL path) the protocols cURL may use.
- Links in feed output are restricted to `http`/`https`; anything else (for example `javascript:`) becomes `#`.
- All links opened with `target="_blank"` now carry `rel="noopener noreferrer"`.
- Added `LIBXML_NONET` when parsing.
- Added `X-Content-Type-Options: nosniff` on the endpoint.

### Fixed

- **`htmlspecialchars()` was applied to the URL before fetching**, which turned `&` into `&amp;` and broke feeds with query strings. Input is no longer HTML-encoded; escaping happens only when building output.
- **Cache filename collisions.** Names were made by stripping punctuation from the URL, so different URLs could share a file. Names are now a SHA-256 hash of the URL.
- **Atom links** took the first `<link>`, which is often `rel="self"` (the feed's own address). The `rel="alternate"` link (or one with no `rel`) is now used.
- **Atom links lacked `target="_blank"`**, unlike RSS. Both now match.
- **A cache write failure turned a good fetch into an error.** The parsed feed is now returned even if the cache can't be written.
- **Non-feed XML** (for example an HTML page that happened to parse) was treated as RSS and produced an empty list. Only documents whose root element is `rss` or `feed` are accepted.
- **`CURLOPT_ENCODING` was set to `"utf-8"`**, which is a character set, not a content encoding. It is now `""` (accept any compression cURL supports).
- **`$rss_count === $this->xml_rss_max`** would never stop if the limit were negative. The limit is now clamped to at least 1 and compared with `>=`.
- **JavaScript:** `addEventListener("load", rssFetch(), false)` called the function immediately and passed its Promise as the listener. It now waits for `DOMContentLoaded`, or runs immediately if the page has already loaded.
- **JavaScript:** the loop variable `i` was an implicit global. Iteration uses `querySelectorAll(...).forEach`.
- **JavaScript:** the feed value was not URL-encoded. It now uses `encodeURIComponent()`.

### Changed

- **cURL is preferred** over streams. The previous code chose streams whenever `allow_url_fopen` was on. Streams remain as a fallback when the cURL extension is missing.
- **Timeouts and limits** on every fetch: connect timeout (up to 5 s), total timeout (default 8 s), 3 redirects, and a 2 MB response cap.
- **Caching** stores the raw response body (no more `asXML()` round trip), written through a temp file and renamed so readers never see a partial file. The cache directory is created if missing.
- **Stale-if-error.** If a refresh fails and an old cached copy exists, the old copy is served.
- **Default user agent** is an honest one (`RssFetchXml/2.0 (personal start page)`) instead of a spoofed browser string. It can be changed in `rss_config.php`.
- **Parallel loading.** All feeds are requested at once, and a failure in one feed no longer prevents the others from loading. Each request has a 15-second client-side timeout where `AbortSignal.timeout` is supported.
- **Endpoint path** can be set with `data-endpoint` on the script tag, so it resolves correctly from pages at any folder depth. The default is `/rss_request.php`.
- Empty feed or item titles fall back to the link.

### Added

- `hasFeed()` and `render()` public methods; `render()` returns `null` for an unknown or unavailable feed.
- Accessibility: `.rss-wrapper` is now a focusable region (`role="region"`, `tabindex="0"`, `aria-label`) so keyboard users can scroll it. The feed container uses `aria-busy`, and the HTML snippet adds `aria-live="polite"` and a `<noscript>` fallback link.
- A visible "Feed unavailable." message when a feed fails to load.
- `rss.css` with theme-friendly variables (`--feed-fg`, `--feed-bg`, `--feed-border`), `overflow-y: auto` instead of `scroll`, `overflow-wrap: anywhere` for long titles, and hover and focus styles.

### Unchanged

- Output markup and class names: `.rss-header`, `.rss-wrapper`, `.rss-link`. Existing grid rules for `.main-feed-block` should keep working.
- The `10rem` fixed height on `.rss-wrapper` and `.rss_div`.
- The 15-minute default cache lifetime and the 10-item default limit (`rss_max`).

### Known limitations

- **No cache lock.** When a cache entry expires, simultaneous visitors can each trigger a fetch.
- **RSS 1.0 (`rdf:RDF`) feeds are not supported.** They are treated as invalid.
- **Feed redirects are limited to http/https and three hops**, but redirect targets are not checked against private address ranges. The allowlist keeps this low risk, since only feed URLs you configure are fetched.
- **The stream fallback** can't match every cURL protection (for example, the redirect-protocol restriction).
- **Cache location.** If `cache_dir` is inside the web root, cache files can be requested directly. Put it outside the web root or deny access to it.

## [1.3.1] PHP class / [2.0] JavaScript

Original version by MT Jordan. Fetched an RSS or Atom feed from a visitor-supplied URL via cURL or `file_get_contents`, cached the parsed XML through `asXML()`, and returned feed HTML as a JSON string.
