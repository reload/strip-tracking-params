<?php

declare(strict_types=1);

namespace Drupal\Tests\strip_tracking_params\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that a site's services.yml can replace the lists.
 */
#[Group('strip_tracking_params')]
#[RunTestsInSeparateProcesses]
final class SiteListTest extends PageCacheTestBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    parent::alter($container);
    // What a site's services.yml does with its parameters.
    $container->setParameter('strip_tracking_params.names', ['ref']);
    $container->setParameter('strip_tracking_params.prefixes', []);
  }

  /**
   * Only the site's own names are removed.
   */
  public function testSiteList(): void {
    $this->get('/strip-tracking-params-test');
    $this->assertCacheHeader('MISS');

    $this->get('/strip-tracking-params-test', ['REF' => 'a']);
    $this->assertCacheHeader('HIT');

    $this->get('/strip-tracking-params-test', ['utm_source' => 'a']);
    $this->assertCacheHeader('MISS');
  }

}
