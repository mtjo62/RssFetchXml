<?php declare(strict_types=1);

require __DIR__ . "/RssFetchXml.php";

$rss_config = require __DIR__ . "/rss_config.php";

header("Content-Type: application/json; charset=utf-8");
header("X-Content-Type-Options: nosniff");

/**
 * @param array<string, string> $payload
 */
function rssRespond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$feed = $_GET["feed"] ?? "";

if (!is_string($feed) || $feed === "") {
    rssRespond(400, ["error" => "Missing feed."]);
}

$rss = new RssFetchXml($rss_config);

if (!$rss->hasFeed($feed)) {
    rssRespond(404, ["error" => "Unknown feed."]);
}

$html = $rss->render($feed);

if ($html === null) {
    rssRespond(502, ["error" => (string)($rss_config["rss_error"] ?? "Feed unavailable.")]);
}

rssRespond(200, ["html" => $html]);

/* EOF rssFetchXml_new.php */
