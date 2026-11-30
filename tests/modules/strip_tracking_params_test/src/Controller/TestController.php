<?php

declare(strict_types=1);

namespace Drupal\strip_tracking_params_test\Controller;

use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Request;

/**
 * Pages for the Strip tracking parameters tests.
 */
final class TestController {

  /**
   * A page with a link that keeps the current query, like a pager.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function page(Request $request): array {
    return [
      '#type' => 'link',
      '#title' => 'Next page',
      '#url' => Url::fromRoute('<current>', [], [
        'query' => ['page' => '1'] + $request->query->all(),
      ]),
      '#cache' => ['contexts' => ['url.query_args']],
    ];
  }

  /**
   * A cacheable redirect to the test page.
   */
  public function redirect(): LocalRedirectResponse {
    return new LocalRedirectResponse(Url::fromRoute('strip_tracking_params_test.page')->toString());
  }

}
