# AGENTS.md

A Drupal module: a stack middleware that removes tracking query
parameters. `README.md` holds what it does and how to run the checks;
this file holds what is not obvious.

- The middleware must run before core's page cache (priority 200), so
  its priority is 210. The kernel tests fail if it runs after.
- Name every parameter with `parse_str()`, never by splitting the raw
  pair. Otherwise the request URI (the page cache key) and the query bag
  can disagree, and a cache entry for the plain URL gets rendered with
  a parameter in it.
- Filter the existing query bag rather than build a new one from the
  kept query string: middlewares that run first may have changed it.
- Requests in tests built with `Request::create()` have a re-encoded
  query string. Build them the way PHP-FPM does when the raw string
  matters (`fpmRequest()` in the unit test).
- Core's page cache middleware keeps the first request's cache ID for
  the rest of the process. The kernel tests reset it before each
  request (`PageCacheTestBase::get()`); use that, not `drupalGet()`.
- While the version is 0.x, write a breaking change as `feat`, never
  with `!` or a `BREAKING CHANGE` footer: semantic-release would release
  1.0.0. Do not edit `CHANGELOG.md`; the release writes it.
