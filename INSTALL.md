# Installation

1. Upload and unpack rssfetchxml.zip to a directory on you web server.
2. Open `rssfetchxml/rss_config.php` and edit the following variables:

```
return [
  "cache_dir"    => __DIR__ . "/cache/", // Keep this outside the web root if you can, or block direct access to it
  "cache_expire" => 3600,                // seconds a cached feed is considered fresh
  "rss_max"      => 12,                  // items shown per feed
  "rss_error"    => "Feed unavailable.",
  "timeout"      => 8,                   // seconds for the whole request
  "max_bytes"    => 2097152,             // 2 MB cap per feed
  "user_agent"   => "RssFetchXml/2.2",
  "title_max"    => 40,                  // longer feed names are shortened with "…" (0 = never)
];

/*
 * Each feed:  "id" => ["url" => "feed address", "title" => "site name", "link" => "site address"]
 *
 * url    required — the RSS or Atom feed
 * title  optional — name shown in the header; leave out to use the feed's own title
 * link   optional — where the header links to; leave out to use the feed's own site link
 *        (if the feed gives its own feed address there, the site's home page is used)
 *
 * The short form still works:  "id" => "https://example.com/feed/"
 */

"feeds" => [
  "scm"    => ["url" => "https://savingcountrymusic.com/feed/", "title" => "", "link" => ""],
  "modcss" => ["url" => "https://modern-css.com/feed/index.xml", "title" => "Modern-CSS.com", "link" => "https://modern-css.com/"],
],
```
3. Add this script link to your HTML template right before the closing `</head>` tag

```js
<!-- In <head> (defer keeps it from blocking the page) -->
<script src="path/to/rss_fetch.js" data-endpoint="path/to/rss_request.php" defer></script>
```

## Usage

1. Add a div element where you want to display the RSS feed. Set the data attribute `data-rss` value as the RSS feed id set in `rss_config.php`.

```
<!-- Where the feed goes. data-rss is now a feed ID from rss_config.php, not a URL -->
<div class="main-feed-block rss-feed" data-rss="scm" aria-live="polite" aria-busy="true">Loading feed…</div>
```
2. This will return a dynamically generated HTML formatted block with the following structure:
```
<div class="main-feed-block rss-feed" data-rss="scm" aria-live="polite" aria-busy="true">
  <div class="rss-header"><a href="https://somesite.com/" target="_blank">Channel Title</a></div>
  <div class="rss-wrapper">
    <div class="rss-link"><a href="https://somesite.com/item.html" target="_blank">Item 1 Title</a></div>
    <div class="rss-link"><a href="https://somesite.com/item2.html" target="_blank">Item 2 Title</a></div>
    <div class="rss-link"><a href="https://somesite.com/item3.html" target="_blank">Item 3 Title</a></div>
  </div>
</div> 
```

3. Link to the provided rss.css script or add the following CSS properties to your current CSS file to format your feed:

```
.main-feed-block {
  --feed-fg: inherit;          /* set to #000 to match your current look */
  --feed-bg: transparent;
  --feed-border: currentColor;
}

/* For demo only */
.rss-wrapper {
  width: 250px;
}

.rss-header {
  padding: .5rem;
  font-weight: bold;
  color: var(--feed-fg);
}

.rss-header a {
  color: inherit;
  text-decoration: none;
}

.rss-wrapper,
.rss_div {
  height: 10rem;               /* set the width to fit your layout */
  padding: .5rem;
  overflow-x: hidden;
  overflow-y: auto;            /* scrollbar only when the list is longer than the box */
  overscroll-behavior: contain;
  border: 1px solid var(--feed-border);
  border-radius: 1rem;
  background: var(--feed-bg);
  color: var(--feed-fg);
}

.rss-link {
  padding-block: .25rem;
}

.rss-link a {
  display: block;
  color: inherit;
  overflow-wrap: anywhere;     /* long titles wrap instead of being cut off */
  text-decoration: none;
}

.rss-link a:hover,
.rss-link a:focus-visible {
  text-decoration: underline;
}

.rss-wrapper:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: 2px;
}
```
## Troubleshooting

1. If your are displaying the custom error message, check that the RSS feed URL is correct. Some site's CDNs may use strict security and are treating you request as a bot and returning forbidden codes. You will need to create a proxy feed from a site such as Google's [https://feedburner.google.com/](https://feedburner.google.com/)

2. If no RSS content or error messages are being displayed, check the cache dir path you set in `rss_config` is valid and exists.  



