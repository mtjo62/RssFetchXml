/**
 * RSS Javascript Function
 *
 * @package RssFetchXml
 * @version 2.1
 * @license MIT
 *
 * Endpoint path comes from the script tag so it works from any page depth:
 * <script src="rss_fetch.js" data-endpoint="/path/to/rssFetchXml_new.php" defer></script>
 */

const RSS_ENDPOINT = document.currentScript?.dataset.endpoint ?? "/rss_request.php";
const RSS_FALLBACK = "Feed unavailable.";
const RSS_TIMEOUT_MS = 15000;

async function loadFeed(el) {
    const feed = el.dataset.rss;

    if (!feed) {
        el.textContent = RSS_FALLBACK;
        el.setAttribute("aria-busy", "false");
        return;
    }

    // Indicate to screen readers that the element is loading
    el.setAttribute("aria-busy", "true");

    try {
        // Native timeout signal provider
        const signal = typeof AbortSignal.timeout === "function" 
            ? AbortSignal.timeout(RSS_TIMEOUT_MS) 
            : undefined;

        const response = await fetch(`${RSS_ENDPOINT}?feed=${encodeURIComponent(feed)}`, { signal });
        
        // Handle non-OK HTTP responses immediately before trying to parse JSON
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const data = await response.json().catch(() => ({}));

        if (typeof data.html !== "string") {
            throw new Error(data.error || "Malformed JSON payload: missing html string");
        }

        // Context: Ensure your server sanitizes data.html to prevent XSS
        el.innerHTML = data.html;
    } catch (err) {
        // Distinguish timeouts from standard network errors in your logs
        if (err.name === "TimeoutError") {
            console.error(`RSS load timed out after ${RSS_TIMEOUT_MS}ms:`, feed);
        } else {
            console.error("RSS load failed:", feed, err);
        }
        el.textContent = RSS_FALLBACK;
    } finally {
        el.setAttribute("aria-busy", "false");
    }
}

function rssFetch() {
    document.querySelectorAll(".rss-feed").forEach(loadFeed);
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", rssFetch);
} else {
    rssFetch();
}


/* EOF rss_fetch.js */
