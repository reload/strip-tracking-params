# Strip tracking parameters

A Drupal module that removes tracking query parameters, such as
`utm_source` and `fbclid`, from requests before Drupal and its page
cache see them.

Drupal's page cache keys on the full URL, query string included. Every
link shared with a campaign tag or a click ID stores another copy of the
same page, and most of those copies are never requested again. Pages
rendered with the parameters also carry them into links that keep the
current query, such as pagers and facets, so one visitor's
`utm_source` reaches everyone the cached page is served to.

With the module:

- Drupal renders and caches the page as if the parameters weren't
  there, so these requests share the plain URL's cache entry.
- The address bar keeps the parameters, so client-side analytics
  (Google Analytics, Matomo, Plausible and the like) still sees them.
- Redirects to the same host get the parameters added back, so campaign
  links to old URLs keep their attribution. Redirects to other hosts are
  left alone.

## Requirements

- PHP 8.3 or later
- Drupal 11.4 or later

## Installation

The module is not on Packagist. Add the GitHub repository to the
site's `composer.json`:

```json
"repositories": [
    {
        "name": "strip_tracking_params",
        "type": "vcs",
        "url": "https://github.com/reload/strip-tracking-params",
        "no-api": true,
        "only": ["reload/strip_tracking_params"]
    }
]
```

`no-api` makes Composer read the repository with git rather than
through the GitHub API, which has a low rate limit for builds that are
not logged in. `only` keeps the entry from providing any other package.

Then require and enable it:

```shell
composer require reload/strip_tracking_params
drush pm:install strip_tracking_params
```

The module has no configuration UI and needs no configuration.

## What it removes

Parameters whose names start with `utm_`, `mtm_` or `pk_`, plus
`_ga`, `_gl`, `_hsenc`, `_hsmi`, `dclid`, `fbclid`, `gbraid`, `gclid`,
`gclsrc`, `igshid`, `li_fat_id`, `mc_cid`, `mc_eid`, `mkt_tok`,
`msclkid`, `srsltid`, `ttclid`, `twclid`, `wbraid` and `yclid`.

Names are matched case-insensitively, after PHP has parsed them, so
`utm.source` and `utm_source[]` count as `utm_source`. The page cache's
key and the query Drupal renders with therefore always agree. The other
parameters keep their order and encoding.

### Changing the list

The lists are container parameters. A site replaces them in its own
`services.yml`, such as `sites/default/services.yml`:

```yaml
parameters:
  strip_tracking_params.names:
    - fbclid
    - gclid
    - ref
  strip_tracking_params.prefixes:
    - utm_
```

Each list replaces the module's list of the same name, so copy the
defaults from `strip_tracking_params.services.yml` to add to them.
Rebuild the cache after changing them.

## Before installing

- Nothing on the server sees the parameters any more:
  `$request->query`, `\Drupal::request()` and the request URI all lack
  them. Code that reads them server-side, such as a form that stores
  `utm_source`, has to read them in the browser instead. Search the
  site's custom code for the names before installing.
- Links that the site builds from the current query lose them. One
  example is a login redirect whose `destination` is built from the
  query: the visitor lands on the page without the parameters after
  logging in.
- The module works inside Drupal. A reverse proxy or CDN in front of
  the site that caches by full URL, such as Varnish or Fastly, still
  stores a copy per URL. Strip the parameters there too, from its cache
  key.

## Development

```shell
composer install
drupal/vendor/bin/phpcs
drupal/vendor/bin/phpstan analyse
drupal/vendor/bin/phpunit --testsuite unit
drupal/vendor/bin/phpunit --testsuite kernel
```

The linters run in Docker through Docker Compose, with pinned images:

```shell
composer lint
```

`composer lint:markdown`, `lint:yaml`, `lint:actions` and
`lint:commits` run one linter each. `lint:commits` checks the commits
since `main`; set `COMMITLINT_FROM` to use another base.

Composer installs a development site into the git-ignored `drupal/` and
links the module into it. The tests run on SQLite, in
`drupal/web/sites/simpletest`.

Releases are made by semantic-release from conventional commits.
