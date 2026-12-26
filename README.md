# Magnet Link

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/tryhackx/flarum-magnet-link.svg)](https://packagist.org/packages/tryhackx/flarum-magnet-link) [![Donate: XMR · BTC · ETH](https://img.shields.io/badge/donate-XMR%20%C2%B7%20BTC%20%C2%B7%20ETH-f26822.svg)](https://github.com/TryHackX/flarum-magnet-link#support-the-project)

A [Flarum](https://flarum.org) extension that turns **magnet links into cards**: the name, the size, seeders and clicks for everyone you allow, and the link itself for nobody else.

![Cards in a post](https://raw.githubusercontent.com/TryHackX/flarum-magnet-link/HEAD/assets/card.webp)

## Support the project

Magnet Link is free and open source under the MIT license, written and maintained in spare time. If it is useful to you, please consider a donation. Any amount helps. Thank you!

<table>
  <thead>
    <tr><th>Currency</th><th>Network</th></tr>
  </thead>
  <tbody>
    <tr><td><b>Monero</b> (XMR)</td><td>Monero</td></tr>
    <tr><td colspan="2"><code>45hvee4Jv7qeAm6SrBzXb9YVjb8DkHtFtFh7qkDMxS9zYX3NRi1dV27MtSdVC5X8T1YVoiG8XFiJkh4p9UncqWGxHi4tiwk</code></td></tr>
    <tr><td><b>Bitcoin</b> (BTC)</td><td>Bitcoin (on-chain)</td></tr>
    <tr><td colspan="2"><code>bc1qncavcek4kknpvykedxas8kxash9kdng990qed2</code></td></tr>
    <tr><td><b>Ethereum</b> (ETH)</td><td>Ethereum (mainnet)</td></tr>
    <tr><td colspan="2"><code>0xa3d38d5Cf202598dd782C611e9F43f342C967cF5</code></td></tr>
  </tbody>
</table>

Send each coin only over the network named beside it; a transfer made over a different network may
never arrive. The same addresses are on the home page of
[tracker.tryhackx.org](https://tracker.tryhackx.org/), so each one can be checked against a second
source before you send.

## What it does

**In posts**
- A pasted magnet link becomes a card, with the `[magnet]` tag or without it. In a code block it stays text.
- The name and the buttons are there at once. Numbers from trackers come a moment later, with the time when they were checked. When trackers are silent, the card shows the last known numbers and says so.
- One click opens the link in the torrent program, copies it, or copies all magnets of a post. People who have no torrent program get a hint what to do.
- Whoever can edit the post can change the name shown on its card.
- When a link in a post is corrected, its clicks and its name stay with it.

**On the list of discussions**
- Pointing at a discussion, or reaching it with the keyboard, shows its magnets and their numbers.
- The number of seeders can stand next to every discussion, on phones too (off by default). It changes at once when the tooltip or a card in the discussion brings newer numbers.

![The list of discussions](https://raw.githubusercontent.com/TryHackX/flarum-magnet-link/HEAD/assets/list.webp)

**On phones**
- The whole name, large buttons, and for guests a card that opens the log-in window.

![Phones: a member and a guest](https://raw.githubusercontent.com/TryHackX/flarum-magnet-link/HEAD/assets/phone.webp)

**For administrators**
- Settings in tabs, a list of all magnets with clicks from the last 7 and 30 days, and a tool that tells why a tracker does not answer.
- Your own tracker can be asked first, about all magnets of a discussion in one question.
- A button on the card that opens the page about the torrent, on your tracker or on any other site. It can be there only for torrents that have your tracker.
- Numbers can be refreshed in the background.
- IP addresses of people who clicked are forgotten after 30 days.

![The administration panel](https://raw.githubusercontent.com/TryHackX/flarum-magnet-link/HEAD/assets/panel.webp)

## Who sees the links

The page has only a random token in place of a link. The server gives the link to a person who is allowed to see it: a member with the permission *See magnet links*, with a confirmed e-mail address if you want so, and guests only when you allow them. E-mails from the forum have a note instead of the link.

Good to know:

- **When the extension is off, posts show the links as plain text to everybody.** Turn on the maintenance mode of Flarum before you switch it off, even for a moment.
- The search of the forum looks through the text of posts, and that includes the links. Somebody who already knows a hash can check whether a post with it exists. In SQLite, and in MySQL with the CJK mode, any part of a link is enough.
- Hiding a post does not cut off people who still have its page open. To cut a link off, switch on *Delete magnets that nothing uses*, delete the post for good and run `php flarum magnet:cleanup --min-age=0`.
- Trackers are chosen by whoever writes the link, so the server never connects to addresses of an internal network. Only the address of your own tracker, typed in the panel, may be one.

## Requirements

- Flarum `^2.1`, PHP `^8.3`
- MySQL, MariaDB, PostgreSQL or SQLite
- For numbers: the PHP extensions `sockets` (UDP trackers, which most public ones are) and `curl` (HTTP and HTTPS trackers). The panel says when one is missing.
- For the daily cleaning and the refreshing in the background: the [Flarum scheduler](https://docs.flarum.org/scheduler)

## Installation and updates

```sh
composer require tryhackx/flarum-magnet-link     # update: composer update tryhackx/flarum-magnet-link
php flarum migrate
php flarum cache:clear
```

Then turn the extension on in the administration panel. If the forum already has posts with magnet links as text, open the tab *Access*, press *Check* below *Old posts* to see which discussions will change, and then *Change*.

## Settings

| Setting | Default | What it does |
|---|---|---|
| Guests see the links | Off | |
| A plain link gets a card too | On | Without the `[magnet]` tag. |
| Seeders on the list of discussions | Off | The last known state of the magnets in the first post. |
| Address of the page about a torrent | Empty | For example `https://tracker.example.org/?hash={hash}`. Adds a button to the card. |
| Ask my tracker first | Empty | For example `http://127.0.0.1:6969/scrape`. |
| Refresh in the background | Off | 20 magnets every 5 minutes, those that somebody looked at in the last week. |
| Ask all trackers from the link | Off | When off, the first one that knows the file is enough. |
| Remember the numbers | On, 300 s | |
| How many magnets to check at once | 4 | On the whole forum. Each one takes one PHP process. |
| Forget IP addresses of clicks after | 30 days | |
| Delete magnets that nothing uses | Off | Check first with `php flarum magnet:cleanup --dry-run`. |

An empty number field means the default value.

### Behind Cloudflare or another proxy

Flarum counts everyone behind a proxy as one person, because it sees only the address of the proxy. The web server has to give it the real one. List the addresses of your proxy, otherwise anybody could pretend to be somebody else.

```apache
# Apache, with mod_remoteip
RemoteIPHeader CF-Connecting-IP
RemoteIPTrustedProxy 203.0.113.0/24
```

```nginx
# nginx
real_ip_header CF-Connecting-IP;
set_real_ip_from 203.0.113.0/24;
```

### When numbers come slowly

The name of every tracker is looked up in DNS first. If the server waits long for names that do not exist, shorten the wait in `/etc/resolv.conf`: `options timeout:1 attempts:1`.

## Commands

| Command | What it does |
|---|---|
| `php flarum magnet:cleanup` | What runs by itself every day: forgets old IP addresses, tidies up after deleted posts and accounts, and deletes magnets that nothing uses if you switched it on. `--dry-run` only counts. `--min-age=0` includes magnets younger than 7 days. `--force` deletes them also when it is off or when there are suspiciously many. |
| `php flarum magnet:reparse` | Turns links of old posts into cards. `--dry-run` only lists the discussions. |
| `php flarum magnet:refresh-stats` | Asks trackers about 20 magnets, the same as the refreshing in the background. `--all` asks once about all magnets, for the first numbers on the list of discussions. |
| `php flarum magnet:retokenize` | Repairs cards that stopped working after the setting `token_salt` was lost. |
| `php flarum magnet:prune-clicks --days=90` | Deletes the history of clicks older than 90 days. The counters stay. |
| `php flarum magnet:prune-bans` | Deletes pauses in counting clicks that are over. |

## Works with

[Homepage Blocks](https://github.com/TryHackX/flarum-homepage-blocks) (sorting and filters by clicks), [Advanced Pages](https://github.com/TryHackX/flarum-advanced-pages) and other extensions that show text with the formatter of Flarum.

Other extensions can use the attributes `hasMagnetLinks` and `magnetSeeders` of a discussion, the sorts `magnetClicksTotal`, `magnetClicksMax`, `magnetLastClicked` and `magnetSeeders` of the API (with `-` for the other direction), and the table `magnet_post_clicks` with the clicks of every magnet in every post.

## Development

This part is only for people who change the code. **The tests run on a throw-away database of their own (SQLite, unless you choose another one), never on the database of a forum.** An installed extension uses the database of your forum, and `php flarum migrate` makes its tables there.

```sh
composer install && composer test:setup && composer test
cd js && npm ci && npm test && npm run build
```

## License

[MIT](LICENSE). The code that talks to trackers, in `src/Scraper`, is a changed copy of [Scrapeer](https://github.com/medariox/scrapeer) under [CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0/), see [NOTICE.md](src/Scraper/NOTICE.md).
