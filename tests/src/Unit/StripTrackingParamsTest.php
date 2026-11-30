<?php

declare(strict_types=1);

namespace Drupal\Tests\strip_tracking_params\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\strip_tracking_params\StackMiddleware\StripTrackingParams;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests the middleware that removes tracking query parameters.
 */
#[CoversClass(StripTrackingParams::class)]
final class StripTrackingParamsTest extends UnitTestCase {

  /**
   * The request the inner kernel received.
   */
  private ?Request $handled = NULL;

  /**
   * Builds the middleware around a kernel that returns the given response.
   *
   * @param \Symfony\Component\HttpFoundation\Response|null $response
   *   The response the inner kernel returns.
   * @param list<string>|null $names
   *   The names to remove, or NULL for the module's defaults.
   * @param list<string>|null $prefixes
   *   The prefixes to remove, or NULL for the module's defaults.
   */
  private function middleware(?Response $response = NULL, ?array $names = NULL, ?array $prefixes = NULL): StripTrackingParams {
    $kernel = new class($this, $response ?? new Response()) implements HttpKernelInterface {

      /**
       * Constructs the test kernel.
       */
      public function __construct(
        private readonly StripTrackingParamsTest $test,
        private readonly Response $response,
      ) {}

      /**
       * {@inheritdoc}
       */
      public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = TRUE): Response {
        $this->test->record($request);
        return $this->response;
      }

    };
    $defaults = Yaml::parseFile(__DIR__ . '/../../../strip_tracking_params.services.yml')['parameters'];
    return new StripTrackingParams(
      $kernel,
      $names ?? $defaults['strip_tracking_params.names'],
      $prefixes ?? $defaults['strip_tracking_params.prefixes'],
    );
  }

  /**
   * Records the request the inner kernel received.
   */
  public function record(Request $request): void {
    $this->handled = $request;
  }

  /**
   * Tracking parameters are removed and the others kept in order.
   */
  public function testStripsTrackingParameters(): void {
    $request = Request::create('https://example.com/news?page=2&utm_source=fb&UTM_Medium=social&fbclid=abc&q=a%20b&gclid=x&mtm_campaign=y&pk_kwd=z');
    $this->middleware()->handle($request);

    $this->assertSame('/news?page=2&q=a%20b', $this->handled?->getRequestUri());
    $this->assertSame(['page' => '2', 'q' => 'a b'], $this->handled->query->all());
    $this->assertSame('https://example.com/news?page=2&q=a%20b', $this->handled->getUri());
  }

  /**
   * A query string with only tracking parameters leaves the plain path.
   */
  public function testStripsWholeQueryString(): void {
    $request = Request::create('https://example.com/news?utm_source=fb&utm_campaign[]=x');
    $this->middleware()->handle($request);

    $this->assertSame('/news', $this->handled?->getRequestUri());
    $this->assertSame([], $this->handled->query->all());
  }

  /**
   * The cache key and the query bag agree on names PHP rewrites.
   *
   * PHP turns "fbclid[" into "fbclid_" and "utm.source" into "utm_source".
   * A parameter must be removed from both, or kept in both, or the page
   * cache entry of the plain URL could be rendered with it.
   *
   * @param array<string, string> $expectedQuery
   *   The query bag the inner kernel should get.
   */
  #[DataProvider('rewrittenNameProvider')]
  public function testMatchesPhpParameterNames(string $queryString, string $expectedUri, array $expectedQuery): void {
    $this->middleware()->handle(self::fpmRequest('/news', $queryString));

    $this->assertSame($expectedUri, $this->handled?->getRequestUri());
    $this->assertSame($expectedQuery, $this->handled->query->all());
  }

  /**
   * Data provider for testMatchesPhpParameterNames().
   *
   * @return array<string, array{string, string, array<string, string>}>
   *   The raw query string, the expected request URI and query bag.
   */
  public static function rewrittenNameProvider(): array {
    return [
      'unmatched bracket' => [
        'fbclid[=evil&utm_source=x',
        '/news?fbclid[=evil',
        ['fbclid_' => 'evil'],
      ],
      'encoded unmatched bracket' => [
        'gclid%5B=evil&page=2&utm_source=x',
        '/news?gclid%5B=evil&page=2',
        ['gclid_' => 'evil', 'page' => '2'],
      ],
      'dot' => ['utm.source=x&page=2', '/news?page=2', ['page' => '2']],
      'plus' => ['utm+source=x&page=2', '/news?page=2', ['page' => '2']],
    ];
  }

  /**
   * A site's own lists replace the defaults, in any case.
   */
  public function testCustomLists(): void {
    $request = Request::create('https://example.com/news?Ref=x&utm_source=fb&CMP_id=1&page=2');
    $this->middleware(names: ['REF'], prefixes: ['cmp_'])->handle($request);

    $this->assertSame('/news?utm_source=fb&page=2', $this->handled?->getRequestUri());
    $this->assertSame(['utm_source' => 'fb', 'page' => '2'], $this->handled->query->all());
  }

  /**
   * An empty prefix doesn't remove every parameter.
   */
  public function testIgnoresEmptyPrefix(): void {
    $request = Request::create('https://example.com/news?page=2');
    $this->middleware(prefixes: [''])->handle($request);

    $this->assertSame($request, $this->handled);
  }

  /**
   * Requests without tracking parameters are passed on unchanged.
   */
  public function testLeavesOtherRequestsAlone(): void {
    $request = Request::create('https://example.com/search?search=utm_source&source=x');
    $this->middleware()->handle($request);

    $this->assertSame($request, $this->handled);
  }

  /**
   * Sub-requests are passed on unchanged.
   */
  public function testLeavesSubRequestsAlone(): void {
    $request = Request::create('https://example.com/news?utm_source=fb');
    $this->middleware()->handle($request, HttpKernelInterface::SUB_REQUEST);

    $this->assertSame($request, $this->handled);
  }

  /**
   * Redirects within the site get the tracking parameters back.
   */
  #[DataProvider('redirectProvider')]
  public function testRestoresParametersOnRedirect(string $location, string $expected): void {
    $request = Request::create('https://example.com/old?utm_source=fb&page=2&fbclid=abc');
    $response = $this->middleware(new RedirectResponse($location))->handle($request);

    $this->assertSame($expected, $response->headers->get('Location'));
  }

  /**
   * Data provider for testRestoresParametersOnRedirect().
   *
   * @return array<string, array{string, string}>
   *   The Location the site sends, and the one the visitor should get.
   */
  public static function redirectProvider(): array {
    return [
      'absolute' => [
        'https://example.com/new?page=2',
        'https://example.com/new?page=2&utm_source=fb&fbclid=abc',
      ],
      'host in other case' => [
        'https://EXAMPLE.com/new',
        'https://EXAMPLE.com/new?utm_source=fb&fbclid=abc',
      ],
      'relative' => ['/new', '/new?utm_source=fb&fbclid=abc'],
      'fragment' => ['/new#top', '/new?utm_source=fb&fbclid=abc#top'],
      'external' => ['https://example.org/', 'https://example.org/'],
      // parse_url() can't find a host in this, so it is left alone.
      'colon in path' => ['/a/b:2024', '/a/b:2024'],
    ];
  }

  /**
   * Builds a request from a raw query string, the way PHP-FPM does.
   *
   * Request::create() re-encodes the query string, which hides the
   * difference between the raw string and the names PHP parses from it.
   */
  private static function fpmRequest(string $path, string $queryString): Request {
    parse_str($queryString, $query);
    return new Request($query, server: [
      'HTTP_HOST' => 'example.com',
      'HTTPS' => 'on',
      'QUERY_STRING' => $queryString,
      'REQUEST_METHOD' => 'GET',
      'REQUEST_URI' => $path . '?' . $queryString,
      'SERVER_PORT' => 443,
    ]);
  }

}
