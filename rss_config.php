<?php declare(strict_types=1);

/**
 * RSS feed configuration
 *
 * Feeds are referenced by ID (data-rss="scm"), never by URL, so visitors
 * cannot make the server fetch arbitrary addresses.
 */

return [
    // Keep this outside the web root if you can, or block direct access to it
    // cache is auto created by the script
    "cache_dir"    => __DIR__ . "/cache/",
    "cache_expire" => 3600,                 // seconds a cached feed is considered fresh
    "rss_max"      => 12,                   // items shown per feed
    "rss_error"    => "Feed unavailable.",
    "timeout"      => 8,                    // seconds for the whole request
    "max_bytes"    => 2097152,              // 2 MB cap per feed
    "user_agent"   => "RssFetchXml/2.2",
    "title_max"    => 40,                   // longer feed names are shortened with "…" (0 = never)

    /*
     * Each feed:  "id" => ["url" => "feed address", "title" => "site name", "link" => "site address"]
     *
     *   url    required — the RSS or Atom feed
     *   title  optional — name shown in the header; leave out to use the feed's own title
     *   link   optional — where the header links to; leave out to use the feed's own site link
     *          (if the feed gives its own feed address there, the site's home page is used)
     *
     * The short form still works:  "id" => "https://example.com/feed/"
     */
    "feeds" => [
        "scm"    => ["url" => "https://savingcountrymusic.com/feed/",  "title" => "",               "link" => ""],
        "modcss" => ["url" => "https://modern-css.com/feed/index.xml", "title" => "Modern-CSS.com", "link" => "https://modern-css.com/"],
    ],
];
