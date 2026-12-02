# RssFetchXml

RssFetchXml is an RSS and Atom reader that uses PHP, Javascript and HTML to display XML and Atom feeds

## About The Project [v2.2.0] 

Replaces [v1.3.1]

Numerous security and efficiency bugs fixed. See CHANGELOG for detailed informtion.

### rssFetchXml Features:

* Avoids using commercial RSS APIs that may require a subscription and fees

* Compact code that simplifies adding an RSS feed to a webpage utilizing PHP's simplexml, cURL and Javascript.

* Does not require allow_url_fopen enabled.
  
* Using simplexml with cURL sends "friendly" RSS requests that CDNs such as Cloudflare may treat as bots with other methods.

* Auto saves cached XML files. 

* Cache dir, cache expiration time, max number of feed links, feed links and custom error message set in config file.

### Built With

* [Javascript](https://developer.mozilla.org/en-US/docs/Web/JavaScript)
* [PHP](https://php.net) (v8.2)

### Prerequisites

* PHP (v8.2+)
* cURL extension enabled
* libxml extension enabled

### License

Distributed under the MIT license. See `LICENSE.txt` for more information.

## Contact

Mike Jordan: mtjo62@gmail.com

Project Link: [https://github.com/mtjo62/RssFetchXml](https://github.com/mtjo62/RssFetchXml)
