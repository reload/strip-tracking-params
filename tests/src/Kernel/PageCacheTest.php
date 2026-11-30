<?php

declare(strict_types=1);

namespace Drupal\Tests\strip_tracking_params\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the middleware together with Drupal's page cache.
 */
#[Group('strip_tracking_params')]
#[RunTestsInSeparateProcesses]
final class PageCacheTest extends PageCacheTestBase {

  /**
   * Requests with tracking parameters share the plain URL's cache entry.
   */
  public function testSharesCacheEntry(): void {
    $this->get('/strip-tracking-params-test');
    $this->assertCacheHeader('MISS');

    $this->get('/strip-tracking-params-test', ['utm_source' => 'a', 'FBCLID' => 'b']);
    $this->assertCacheHeader('HIT');

    $this->get('/strip-tracking-params-test', ['q' => 'a', 'utm_source' => 'a']);
    $this->assertCacheHeader('MISS');
  }

  /**
   * Links in the page don't carry the tracking parameters.
   */
  public function testLinksLeaveParametersOut(): void {
    $this->get('/strip-tracking-params-test', ['utm_source' => 'a', 'q' => 'b']);
    $this->assertCacheHeader('MISS');

    $href = $this->getSession()->getPage()->findLink('Next page')?->getAttribute('href');
    $this->assertSame('/strip-tracking-params-test?page=1&q=b', $href);
  }

  /**
   * A cached redirect gives each request its own tracking parameters.
   */
  public function testCachedRedirectRestoresParameters(): void {
    $this->getSession()->getDriver()->getClient()->followRedirects(FALSE);

    $this->get('/strip-tracking-params-test/redirect', ['utm_source' => 'a']);
    $this->assertCacheHeader('MISS');
    $this->assertSame('/strip-tracking-params-test?utm_source=a', $this->getSession()->getResponseHeader('Location'));

    $this->get('/strip-tracking-params-test/redirect', ['utm_source' => 'b']);
    $this->assertCacheHeader('HIT');
    $this->assertSame('/strip-tracking-params-test?utm_source=b', $this->getSession()->getResponseHeader('Location'));
  }

}
