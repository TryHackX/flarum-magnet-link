# Scrapeer

The code in this folder comes from [Scrapeer](https://github.com/medariox/scrapeer) by medariox, which is based on the work of Johannes Zinnau. It is under the [Creative Commons Attribution-ShareAlike 3.0](https://creativecommons.org/licenses/by-sa/3.0/) license, and so are the changes described here. The rest of the extension is under the MIT license.

It is a copy and not a Composer package, because the changes below are not published anywhere else. `composer audit` does not look at it.

## Changes made by TryHackX

- `Scraper.php` asks one tracker about up to 64 torrents and reads the answer. Announcing, asking several trackers in one call and the engine without cURL are gone.
- `ScraperViaFix.php` makes the connections. The name of a tracker is looked up once, checked, and the connection goes to exactly that address, also after a redirect, so the address cannot change between the check and the connection. HTTPS certificates are always checked. IPv6 works for HTTP and UDP.
- The size of an answer is limited, and redirects are not followed unless allowed.
- The address of statistics keeps the path and the query of the link: `/x/announce?key=1` becomes `/x/scrape?key=1`.
- A torrent with people who only download is known, not missing. A UDP tracker does not know a torrent when all three numbers are zero.
