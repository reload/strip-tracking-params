<?php

declare(strict_types=1);

namespace Drupal\strip_tracking_params\StackMiddleware;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Removes tracking query parameters before Drupal handles the request.
 *
 * Campaign and click IDs such as utm_source or fbclid make every shared
 * link a new URL. The page cache keys on the full URL, so each one stores
 * another copy of the same page. Without them, these requests share the
 * cache entry of the plain URL, and links in the rendered page don't carry
 * one visitor's tracking parameters to others.
 *
 * The browser's address bar keeps the parameters, so client-side analytics
 * still sees them. Redirects to this site get them added back, so they
 * survive redirects to a page's current URL.
 */
final class StripTrackingParams implements HttpKernelInterface {

  /**
   * Parameter names to remove, in lower case.
   *
   * @var list<string>
   */
  private readonly array $names;

  /**
   * Parameter name prefixes to remove, in lower case.
   *
   * @var list<string>
   */
  private readonly array $prefixes;

  /**
   * Constructs the middleware.
   *
   * @param \Symfony\Component\HttpKernel\HttpKernelInterface $httpKernel
   *   The decorated kernel.
   * @param array<string> $names
   *   Parameter names to remove, matched case-insensitively.
   * @param array<string> $prefixes
   *   Parameter name prefixes to remove, matched case-insensitively.
   */
  public function __construct(
    private readonly HttpKernelInterface $httpKernel,
    array $names,
    array $prefixes,
  ) {
    $this->names = array_values(array_map('strtolower', $names));
    $this->prefixes = array_values(array_filter(
      array_map('strtolower', $prefixes),
      // An empty prefix would match every parameter.
      static fn (string $prefix): bool => $prefix !== '',
    ));
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = TRUE): Response {
    $queryString = (string) $request->server->get('QUERY_STRING', '');
    if ($type !== self::MAIN_REQUEST || $queryString === '') {
      return $this->httpKernel->handle($request, $type, $catch);
    }

    // Filter the raw query string, so the parameters that are kept keep
    // their order and encoding.
    $kept = [];
    $stripped = [];
    foreach (explode('&', $queryString) as $pair) {
      if ($pair === '') {
        continue;
      }
      if ($this->isTracking(self::baseName($pair))) {
        $stripped[] = $pair;
      }
      else {
        $kept[] = $pair;
      }
    }

    if ($stripped === []) {
      return $this->httpKernel->handle($request, $type, $catch);
    }

    $keptQueryString = implode('&', $kept);
    $server = $request->server->all();
    $server['QUERY_STRING'] = $keptQueryString;
    $path = explode('?', (string) $request->server->get('REQUEST_URI', ''), 2)[0];
    $server['REQUEST_URI'] = $path . ($keptQueryString !== '' ? '?' . $keptQueryString : '');
    // Filter the query bag rather than parse the kept string again: earlier
    // middlewares may have changed it.
    $query = array_filter(
      $request->query->all(),
      fn ($name): bool => !$this->isTracking(strtolower((string) $name)),
      ARRAY_FILTER_USE_KEY,
    );

    $response = $this->httpKernel->handle($request->duplicate($query, server: $server), $type, $catch);

    if ($response->isRedirect()) {
      $location = (string) $response->headers->get('Location');
      if (self::isSameHost($location, $request)) {
        $response->headers->set('Location', self::appendQuery($location, implode('&', $stripped)));
      }
    }

    return $response;
  }

  /**
   * Returns the lower-case parameter name of a raw "name=value" pair.
   *
   * PHP's own parser names the parameter, so the name always matches the
   * key PHP gives it in the query bag. It turns "name[key]" into "name",
   * and "a.b", "a b" and an unmatched "a[b" into "a_b".
   */
  private static function baseName(string $pair): string {
    parse_str($pair, $parsed);
    return strtolower((string) array_key_first($parsed));
  }

  /**
   * Tells whether a lower-case parameter name is a tracking parameter.
   */
  private function isTracking(string $name): bool {
    if (in_array($name, $this->names, TRUE)) {
      return TRUE;
    }
    foreach ($this->prefixes as $prefix) {
      if (str_starts_with($name, $prefix)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Tells whether a Location header points to the host of the request.
   */
  private static function isSameHost(string $location, Request $request): bool {
    // parse_url() returns FALSE for some relative paths, such as "/a:2024".
    $host = parse_url($location, PHP_URL_HOST);
    return $host === NULL || (is_string($host) && strcasecmp($host, $request->getHost()) === 0);
  }

  /**
   * Appends a raw query string to a URL, before any fragment.
   */
  private static function appendQuery(string $url, string $query): string {
    $parts = explode('#', $url, 2);
    $url = $parts[0] . (str_contains($parts[0], '?') ? '&' : '?') . $query;
    return isset($parts[1]) ? $url . '#' . $parts[1] : $url;
  }

}
