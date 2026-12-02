<?php declare(strict_types=1);

/**
 * RssFetchXml tests — run with PHP 8+ (cURL or allow_url_fopen).
 *
 *   1. Serve the test feeds:  cd tests/feeds && python3 -m http.server 8781 --bind 127.0.0.1
 *      (logging to tests/http.log so the 304 check can read it:  ... > ../http.log 2>&1 &)
 *   2. Run:                   php tests/run.php
 *
 * Prints PASS / FAIL per check and exits 1 if anything fails.
 */

require dirname(__DIR__) . "/RssFetchXml.php";

$B     = "http://127.0.0.1:8781";
$cache = sys_get_temp_dir() . "/rssfetchxml-tests-" . getmypid();
$log   = __DIR__ . "/http.log";
$fails = 0;

function check(string $name, bool $ok): void
{
    global $fails;
    echo ($ok ? "PASS  " : "FAIL  ") . $name . "\n";
    if (!$ok) {
        $fails++;
    }
}

/** @return array{link: string, shown: string, hover: string, aria: string} */
function header_of(?string $html): array
{
    preg_match('#<div class="rss-header"><a href="([^"]*)"[^>]*?(?: title="([^"]*)")?>([^<]*)</a>#', (string)$html, $m);
    preg_match('#aria-label="([^"]*)"#', (string)$html, $a);
    $d = static fn(string $s): string => html_entity_decode($s, ENT_QUOTES, "UTF-8");

    return ["link" => $d($m[1] ?? ""), "hover" => $d($m[2] ?? ""), "shown" => $d($m[3] ?? ""), "aria" => $d($a[1] ?? "")];
}

if (@file_get_contents("$B/good.xml") === false) {
    fwrite(STDERR, "Test feed server isn't running on 8781. See the top of this file.\n");
    exit(2);
}

$config = [
    "cache_dir" => $cache, "cache_expire" => 3600, "rss_max" => 10, "title_max" => 40, "timeout" => 5,
    "feeds" => [
        "self"     => "$B/self.xml",
        "self_cfg" => ["url" => "$B/self.xml", "title" => "My Name", "link" => "https://example.com/"],
        "feedpath" => "$B/feedpath.xml",
        "good"     => "$B/good.xml",
        "atom"     => "$B/atom.xml",
        "notfeed"  => "$B/notfeed.xml",
        "missing"  => "$B/nope.xml",
        "badlink"  => ["url" => "$B/good.xml", "link" => "javascript:alert(1)"],
        "badurl"   => "ftp://example.com/feed",
        "nourl"    => ["title" => "No URL"],
    ],
];
$rss = new RssFetchXml($config);

// Allowlist
check("short-form and array entries are accepted", $rss->hasFeed("self") && $rss->hasFeed("self_cfg"));
check("non-http feed URL is rejected", !$rss->hasFeed("badurl"));
check("array entry without url is rejected", !$rss->hasFeed("nourl"));

// Header: title and link
$h = header_of($html = $rss->render("self"));
check("feed linking to itself -> site home page", $h["link"] === "$B/");
check("long title shortened to 40 chars with …", mb_strlen($h["shown"]) === 40 && str_ends_with($h["shown"], "…"));
check("full title kept on hover and in aria-label", str_starts_with($h["hover"], "The Extremely Long") && $h["aria"] === $h["hover"]);
$h = header_of($rss->render("self_cfg"));
check("config title and link win over the XML", $h["shown"] === "My Name" && $h["link"] === "https://example.com/" && $h["hover"] === "");
check("XML link that is another feed URL -> home page", header_of($rss->render("feedpath"))["link"] === "$B/");
check("proper XML site link is kept", header_of($rss->render("good"))["link"] === "$B/blog/");
check("Atom with only rel=self -> home page", header_of($rss->render("atom"))["link"] === "$B/");
check("non-http config link is ignored", header_of($rss->render("badlink"))["link"] === "$B/blog/");

// Items and safety
check("all items listed", substr_count((string)$html, 'class="rss-link"') === 3);
check("HTML in titles is escaped", str_contains((string)$html, "&lt;script&gt;") && !str_contains((string)$html, "<script>"));
check("javascript: item links are removed", !str_contains((string)$html, "javascript:"));
check("empty item title falls back to its link", str_contains((string)$html, ">$B/posts/3<"));

// Failures
check("non-feed document -> null", $rss->render("notfeed") === null);
check("missing feed -> null", $rss->render("missing") === null);
check("unknown id -> null", $rss->render("nosuch") === null);

// Caching and conditional requests
@array_map("unlink", glob("$cache/*") ?: []);
$c = ["cache_dir" => $cache, "cache_expire" => 3600, "timeout" => 3, "feeds" => ["g" => "$B/good.xml"]];
(new RssFetchXml($c))->render("g");
$xml_file = glob("$cache/*.xml")[0] ?? "";
check("feed cached with its validators", $xml_file !== "" && is_file(substr($xml_file, 0, -4) . ".json"));
$before = is_file($log) ? count(file($log)) : 0;
(new RssFetchXml($c))->render("g");
check("fresh cache -> no network request", !is_file($log) || count(file($log)) === $before);
touch($xml_file, time() - 7200);
clearstatcache();
$out = (new RssFetchXml($c))->render("g");
clearstatcache();
$lines = is_file($log) ? file($log) : [];
$last  = (string)end($lines);
check("expired cache -> conditional request answered 304", !is_file($log) || str_contains($last, '" 304 '));
check("304 reuses the cached copy and restarts its clock", str_contains((string)$out, "Good Site") && time() - filemtime($xml_file) < 5);

$dead = "http://127.0.0.1:8799";
copy($xml_file, "$cache/" . hash("sha256", "$dead/good.xml") . ".xml");
$d = ["cache_dir" => $cache, "cache_expire" => 0, "timeout" => 2, "feeds" => ["up" => "$dead/good.xml", "none" => "$dead/x.xml"]];
check("site down + old copy -> old copy served", str_contains((string)(new RssFetchXml($d))->render("up"), "Good Site"));
check("site down + no copy -> null", (new RssFetchXml($d))->render("none") === null);

@array_map("unlink", glob("$cache/*") ?: []);
@rmdir($cache);
echo $fails ? "\n$fails check(s) failed.\n" : "\nAll checks passed.\n";
exit($fails ? 1 : 0);
