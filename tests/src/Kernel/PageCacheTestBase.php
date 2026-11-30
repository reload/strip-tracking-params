<?php

declare(strict_types=1);

namespace Drupal\Tests\strip_tracking_params\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceModifierInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\Traits\Core\Cache\PageCachePolicyTrait;
use Drupal\page_cache\StackMiddleware\PageCache;

/**
 * Base for kernel tests that make requests through the page cache.
 */
abstract class PageCacheTestBase extends KernelTestBase implements ServiceModifierInterface {

  use PageCachePolicyTrait {
    alter as alterPageCachePolicy;
  }

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'page_cache',
    'strip_tracking_params',
    'strip_tracking_params_test',
    'system',
  ];

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    // Let the page cache run on the command line.
    $this->alterPageCachePolicy($container);
  }

  /**
   * Requests a page, as a new visitor would.
   *
   * @param string $path
   *   The path.
   * @param array<string, string> $query
   *   The query parameters.
   */
  protected function get(string $path, array $query = []): void {
    // The page cache middleware keeps the first request's cache ID for the
    // rest of the process, and a kernel test serves every request from one.
    $pageCache = $this->container->get('http_middleware.page_cache');
    (new \ReflectionProperty(PageCache::class, 'cid'))->setValue($pageCache, NULL);
    $this->drupalGet($path, $query === [] ? [] : ['query' => $query]);
  }

  /**
   * Asserts the page cache's response header.
   */
  protected function assertCacheHeader(string $expected): void {
    $this->assertSame($expected, $this->getSession()->getResponseHeader('X-Drupal-Cache'));
  }

}
