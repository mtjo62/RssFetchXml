<?php declare(strict_types=1);

/**
 * RSS/Atom aggregator utilizing libxml and cURL
 *
 * @package RssFetchXml
 * @version 2.2.0
 * @license MIT
 *
 * Based on RssFetchXml 1.3.1 by MT Jordan.
 *
 * Changes from 1.3.1:
 *  - Feeds are looked up by ID from an allowlist (no visitor-supplied URLs)
 *  - Only http/https; timeouts, redirect limit and size cap on every fetch
 *  - Cache keyed by hash, written atomically, stale copy served if a refresh fails
 *  - Feed links limited to http/https (blocks javascript: links)
 *  - Atom links use rel="alternate" instead of the first <link>
 *  - Config is passed in rather than read from a global
 *
 * Changes in 2.1.0:
 *  - Conditional requests: ETag / Last-Modified are stored beside each cached
 *    feed and sent back as If-None-Match / If-Modified-Since, so unchanged
 *    feeds answer 304 Not Modified instead of resending the whole document
 *
 * Changes in 2.2.0:
 *  - Each feed can set its own 'title' and 'link' in the config; they win over
 *    the feed's XML. A plain URL string still works as before.
 *  - When no link is set, a feed "site link" that is really the feed's own
 *    address (or another feed URL) is replaced with the site's home page
 *  - 'title_max' shortens long names with "…"; the full name stays in the
 *    link's title (hover) and the region's aria-label
 */
class RssFetchXml
{
    private string $cacheDir;
    private int $cacheExpire;
    private int $maxItems;
    private int $timeout;
    private int $maxBytes;
    private string $userAgent;
    private int $titleMax;

    /** @var array<string, array{url: string, title: string, link: string}> */
    private array $feeds = [];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config)
    {
        $this->cacheDir    = rtrim((string)($config["cache_dir"] ?? sys_get_temp_dir()), "/\\") . "/";
        $this->cacheExpire = max(0, (int)($config["cache_expire"] ?? 900));
        $this->maxItems    = max(1, (int)($config["rss_max"] ?? 10));
        $this->timeout     = max(1, (int)($config["timeout"] ?? 8));
        $this->maxBytes    = max(1024, (int)($config["max_bytes"] ?? 2097152));
        $this->userAgent   = (string)($config["user_agent"] ?? "RssFetchXml/2.0");
        $this->titleMax    = max(0, (int)($config["title_max"] ?? 0));   // 0 = never shorten

        $feeds = $config["feeds"] ?? [];

        if (is_array($feeds)) {
            foreach ($feeds as $id => $entry) {
                // "id" => "https://…/feed/"   or   "id" => ["url" => …, "title" => …, "link" => …]
                $url   = is_array($entry) ? (string)($entry["url"] ?? "") : (is_string($entry) ? $entry : "");
                $title = is_array($entry) && is_string($entry["title"] ?? null) ? trim($entry["title"]) : "";
                $link  = is_array($entry) && is_string($entry["link"] ?? null) ? trim($entry["link"]) : "";

                if ($this->isHttpUrl($url)) {
                    $this->feeds[(string)$id] = [
                        "url"   => trim($url),
                        "title" => $title,
                        "link"  => $this->isHttpUrl($link) ? $link : "",
                    ];
                }
            }
        }
    }

    /**
     * Is this feed ID in the allowlist?
     */
    public function hasFeed(string $feed_id): bool
    {
        return isset($this->feeds[$feed_id]);
    }

    /**
     * Return feed HTML, or null if the feed is unknown or unavailable
     */
    public function render(string $feed_id): ?string
    {
        if (!$this->hasFeed($feed_id)) {
            return null;
        }

        $feed = $this->feeds[$feed_id];
        $xml  = $this->loadXml($feed["url"]);

        if ($xml === null) {
            return null;
        }

        return $xml->getName() === "feed" ? $this->formatAtom($xml, $feed) : $this->formatRss($xml, $feed);
    }

    /**********************************************
     * Loading and caching
     *********************************************/

    /**
     * Fresh cache -> conditional network request -> stale cache
     */
    private function loadXml(string $url): ?SimpleXMLElement
    {
        $base       = $this->cacheDir . hash("sha256", $url);
        $cache_file = $base . ".xml";
        $meta_file  = $base . ".json";
        $stale      = is_file($cache_file) ? $this->parseFile($cache_file) : null;
        $cache_age  = $stale !== null ? time() - (int)filemtime($cache_file) : PHP_INT_MAX;

        if ($stale !== null && $cache_age < $this->cacheExpire) {
            return $stale;
        }

        // Only ask "has it changed?" when there is a usable old copy to fall back on
        $validators = $stale !== null ? $this->readMeta($meta_file) : [];
        $response   = $this->fetch($url, $validators);

        if ($response !== null) {
            if ($response["status"] === 304 && $stale !== null) {
                // Still current: restart the freshness clock without rewriting the file
                @touch($cache_file);

                return $stale;
            }

            if ($response["status"] === 200) {
                $xml = $this->parseString($response["body"]);

                if ($xml !== null) {
                    $this->writeCache($cache_file, $meta_file, $response);

                    return $xml;
                }
            }
        }

        // Refresh failed: an old copy beats an error message
        return $stale;
    }

    private function parseFile(string $file): ?SimpleXMLElement
    {
        $body = file_get_contents($file);

        return is_string($body) ? $this->parseString($body) : null;
    }

    /**
     * Parse XML and accept only RSS 2.0 or Atom documents
     */
    private function parseString(string $body): ?SimpleXMLElement
    {
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);

        if (!$xml instanceof SimpleXMLElement) {
            return null;
        }

        return in_array($xml->getName(), ["rss", "feed"], true) ? $xml : null;
    }

    /**
     * Stored ETag / Last-Modified for a cached feed
     *
     * @return array{etag: string, last_modified: string}|array{}
     */
    private function readMeta(string $meta_file): array
    {
        $raw  = is_file($meta_file) ? file_get_contents($meta_file) : false;
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($data)) {
            return [];
        }

        return [
            "etag"          => $this->cleanValidator($data["etag"] ?? ""),
            "last_modified" => $this->cleanValidator($data["last_modified"] ?? ""),
        ];
    }

    /**
     * Store the feed body and its validators (each through a temp file)
     *
     * @param array{status: int, body: string, etag: string, last_modified: string} $response
     */
    private function writeCache(string $cache_file, string $meta_file, array $response): void
    {
        if (!$this->atomicWrite($cache_file, $response["body"])) {
            return;
        }

        if ($response["etag"] !== "" || $response["last_modified"] !== "") {
            $meta = json_encode(["etag" => $response["etag"], "last_modified" => $response["last_modified"]]);

            if (is_string($meta) && $this->atomicWrite($meta_file, $meta)) {
                return;
            }
        }

        // No validators (or they could not be saved): never leave stale ones behind
        if (is_file($meta_file)) {
            @unlink($meta_file);
        }
    }

    /**
     * Write through a temp file so readers never see half a file
     */
    private function atomicWrite(string $file, string $data): bool
    {
        if (!is_dir($this->cacheDir) && !@mkdir($this->cacheDir, 0750, true) && !is_dir($this->cacheDir)) {
            return false;
        }

        $tmp = tempnam($this->cacheDir, "rss");

        if ($tmp === false) {
            return false;
        }

        if (file_put_contents($tmp, $data) === false || !@rename($tmp, $file)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    /**
     * Header values come from a remote server and are sent back to it,
     * so keep them printable, single-line and short
     *
     * @param mixed $value
     */
    private function cleanValidator($value): string
    {
        if (!is_string($value)) {
            return "";
        }

        return substr((string)preg_replace('/[\x00-\x1F\x7F]/', "", trim($value)), 0, 255);
    }

    /**********************************************
     * Fetching
     *********************************************/

    /**
     * @param array{etag?: string, last_modified?: string} $validators
     * @return array{status: int, body: string, etag: string, last_modified: string}|null
     */
    private function fetch(string $url, array $validators): ?array
    {
        $request_headers = [];

        if (($validators["etag"] ?? "") !== "") {
            $request_headers[] = "If-None-Match: " . $validators["etag"];
        }

        if (($validators["last_modified"] ?? "") !== "") {
            $request_headers[] = "If-Modified-Since: " . $validators["last_modified"];
        }

        return function_exists("curl_init")
            ? $this->fetchCurl($url, $request_headers)
            : $this->fetchStream($url, $request_headers);
    }

    /**
     * @param array<int, string> $request_headers
     * @return array{status: int, body: string, etag: string, last_modified: string}|null
     */
    private function fetchCurl(string $url, array $request_headers): ?array
    {
        $ch = curl_init($url);

        if ($ch === false) {
            return null;
        }

        $body  = "";
        $lines = [];
        $max   = $this->maxBytes;

        curl_setopt_array($ch, [
            CURLOPT_USERAGENT       => $this->userAgent,
            CURLOPT_HTTPHEADER      => $request_headers,
            CURLOPT_CONNECTTIMEOUT  => min(5, $this->timeout),
            CURLOPT_TIMEOUT         => $this->timeout,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 3,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_ENCODING        => "",   // accept whatever compression cURL supports
            CURLOPT_HEADERFUNCTION  => static function ($handle, string $line) use (&$lines): int {
                $lines[] = trim($line);

                return strlen($line);
            },
            // Stop the transfer once the size cap is passed
            CURLOPT_WRITEFUNCTION   => static function ($handle, string $chunk) use (&$body, $max): int {
                $body .= $chunk;

                return strlen($body) > $max ? 0 : strlen($chunk);
            },
        ]);

        if (curl_exec($ch) === false) {
            return null;
        }

        return $this->buildResponse($lines, $body);
    }

    /**
     * Fallback when the cURL extension is missing
     *
     * @param array<int, string> $request_headers
     * @return array{status: int, body: string, etag: string, last_modified: string}|null
     */
    private function fetchStream(string $url, array $request_headers): ?array
    {
        if (!ini_get("allow_url_fopen")) {
            return null;
        }

        $http = [
            "user_agent"      => $this->userAgent,
            "timeout"         => $this->timeout,
            "follow_location" => 1,
            "max_redirects"   => 3,
            "ignore_errors"   => true,   // lets 304 and other statuses through for inspection
        ];

        if ($request_headers !== []) {
            $http["header"] = implode("\r\n", $request_headers);
        }

        // @ keeps warnings out of the output; failure is handled via the return value
        $body = @file_get_contents($url, false, stream_context_create(["http" => $http]), 0, $this->maxBytes + 1);

        if (!is_string($body) || strlen($body) > $this->maxBytes) {
            return null;
        }

        $lines = function_exists("http_get_last_response_headers")
            ? (http_get_last_response_headers() ?? [])      // PHP 8.4+
            : ($http_response_header ?? []);

        return $this->buildResponse($lines, $body);
    }

    /**
     * Turn raw header lines into a result: 200 with a body, or 304
     *
     * With redirects there are several status lines; the last response counts.
     *
     * @param array<int, string> $lines
     * @return array{status: int, body: string, etag: string, last_modified: string}|null
     */
    private function buildResponse(array $lines, string $body): ?array
    {
        $status  = 0;
        $headers = [];

        foreach ($lines as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match) === 1) {
                $status  = (int)$match[1];
                $headers = [];

                continue;
            }

            $pos = strpos($line, ":");

            if ($pos !== false) {
                $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }

        if ($status === 304) {
            return ["status" => 304, "body" => "", "etag" => "", "last_modified" => ""];
        }

        if ($status === 200 && $body !== "") {
            return [
                "status"        => 200,
                "body"          => $body,
                "etag"          => $this->cleanValidator($headers["etag"] ?? ""),
                "last_modified" => $this->cleanValidator($headers["last-modified"] ?? ""),
            ];
        }

        return null;
    }

    /**********************************************
     * Formatting
     *********************************************/

    /**
     * @param array{url: string, title: string, link: string} $feed
     */
    private function formatRss(SimpleXMLElement $xml, array $feed): string
    {
        $channel = $xml->channel;
        $title   = $feed["title"] !== "" ? $feed["title"] : $this->text($channel->title);
        $link    = $feed["link"] !== "" ? $feed["link"] : $this->siteLink($this->text($channel->link), $feed["url"]);
        $items   = [];

        foreach ($channel->item as $item) {
            $items[] = [$this->text($item->title), $this->text($item->link)];

            if (count($items) >= $this->maxItems) {
                break;
            }
        }

        return $this->buildHtml($title, $link, $items);
    }

    /**
     * @param array{url: string, title: string, link: string} $feed
     */
    private function formatAtom(SimpleXMLElement $xml, array $feed): string
    {
        $items = [];

        foreach ($xml->entry as $entry) {
            $items[] = [$this->text($entry->title), $this->atomHref($entry)];

            if (count($items) >= $this->maxItems) {
                break;
            }
        }

        $title = $feed["title"] !== "" ? $feed["title"] : $this->text($xml->title);
        $link  = $feed["link"] !== "" ? $feed["link"] : $this->siteLink($this->atomHref($xml), $feed["url"]);

        return $this->buildHtml($title, $link, $items);
    }

    /**
     * The site's own page for the feed header.
     *
     * Some feeds put their own feed address (or another feed URL) where the site
     * link belongs. Those, and missing or non-http links, become the home page of
     * the host the feed is served from.
     */
    private function siteLink(string $link, string $feed_url): string
    {
        if ($this->isHttpUrl($link) && !$this->sameUrl($link, $feed_url) && !$this->looksLikeFeed($link)) {
            return $link;
        }

        return $this->homePage($feed_url);
    }

    private function sameUrl(string $a, string $b): bool
    {
        $norm = static fn(string $u): string => strtolower(rtrim((string)preg_replace('#^https?://(www\.)?#i', "", trim($u)), "/"));

        return $norm($a) === $norm($b);
    }

    /**
     * Paths like /feed, /rss, /atom.xml, /index.xml, /feed.rss — or ?feed=… queries
     */
    private function looksLikeFeed(string $url): bool
    {
        $path  = strtolower((string)(parse_url($url, PHP_URL_PATH) ?? ""));
        $query = strtolower((string)(parse_url($url, PHP_URL_QUERY) ?? ""));

        return preg_match('#(/(feed|rss|atom)/?|\.(xml|rss|atom|rdf))$#', $path) === 1
            || preg_match('#(^|&)(feed|format)=(rss|atom|feed|rss2)#', $query) === 1;
    }

    private function homePage(string $url): string
    {
        $p = parse_url($url);

        if ($p === false || !isset($p["scheme"], $p["host"])) {
            return "";
        }

        return strtolower($p["scheme"]) . "://" . $p["host"] . (isset($p["port"]) ? ":" . $p["port"] : "") . "/";
    }

    /**
     * Shorten to title_max characters with "…" (0 = leave as is)
     */
    private function shorten(string $text): string
    {
        if ($this->titleMax === 0) {
            return $text;
        }

        $len = function_exists("mb_strlen") ? mb_strlen($text, "UTF-8") : strlen($text);

        if ($len <= $this->titleMax) {
            return $text;
        }

        $cut = function_exists("mb_substr") ? mb_substr($text, 0, $this->titleMax - 1, "UTF-8") : substr($text, 0, $this->titleMax - 1);

        return rtrim($cut) . "…";
    }

    /**
     * First alternate link (or link without rel); skips rel="self" and friends
     */
    private function atomHref(SimpleXMLElement $node): string
    {
        foreach ($node->link as $link) {
            $href = trim((string)($link["href"] ?? ""));
            $rel  = (string)($link["rel"] ?? "");

            if ($href !== "" && ($rel === "" || $rel === "alternate")) {
                return $href;
            }
        }

        return "";
    }

    /**
     * Build the same markup as 1.3.1 so existing CSS keeps working
     *
     * @param array<int, array{0: string, 1: string}> $items [title, link]
     */
    private function buildHtml(string $title, string $link, array $items): string
    {
        $title = $title !== "" ? $title : ((string)(parse_url($link, PHP_URL_HOST) ?? "") ?: $link);
        $shown = $this->shorten($title);

        $html = sprintf(
            '<div class="rss-header"><a href="%s" target="_blank" rel="noopener noreferrer"%s>%s</a></div>',
            $this->href($link),
            $shown !== $title ? ' title="' . $this->esc($title) . '"' : "",
            $this->esc($shown)
        );

        $html .= sprintf(
            '<div class="rss-wrapper" role="region" tabindex="0" aria-label="%s">',
            $this->esc($title)
        );

        foreach ($items as [$item_title, $item_link]) {
            $item_title = $item_title !== "" ? $item_title : $item_link;

            if ($item_title === "") {
                continue;
            }

            $html .= sprintf(
                '<div class="rss-link"><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></div>',
                $this->href($item_link),
                $this->esc($item_title)
            );
        }

        return $html . "</div>";
    }

    /**********************************************
     * Helpers
     *********************************************/

    private function text(?SimpleXMLElement $node): string
    {
        return $node === null ? "" : trim((string)$node);
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
    }

    /**
     * Escaped URL for an href, or "#" unless it is http/https
     */
    private function href(string $url): string
    {
        return $this->isHttpUrl($url) ? $this->esc($url) : "#";
    }

    private function isHttpUrl(string $url): bool
    {
        $parts = parse_url(trim($url));

        if ($parts === false || !isset($parts["scheme"], $parts["host"])) {
            return false;
        }

        return in_array(strtolower($parts["scheme"]), ["http", "https"], true);
    }
}

/* EOF RssFetchXml.php */
