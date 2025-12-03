<?php

namespace Drupal\rootid_callhome\EventSubscriber;

use Drupal\Core\Config\ConfigManagerInterface;
use Drupal\Core\EventSubscriber\HttpExceptionSubscriberBase;
use Drupal\Core\Utility\Error;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

class CallHomeExceptionSubscriber implements EventSubscriberInterface {
  // Implementation of the event subscriber to handle exceptions and report them to callhome.
  protected $configManager;

  public function __construct(ConfigManagerInterface $config_manager) {
    $this->configManager = $config_manager;
  }

  public static function getSubscribedEvents() {
    $events[KernelEvents::EXCEPTION][] = ['onException', -10];
    return $events;
  }

  public function onException(ExceptionEvent $event) {
    // Instead of handling the exception, we're just reporting it back home.
    $exception = $event->getThrowable();
    $error = Error::decodeException($exception);
    $siteName = \Drupal::config('system.site')->get('name');


    // Check to see if call home is enabled.
    $config = $this->configManager->getConfigFactory()->get('rootid_callhome.settings');
    $enabled = $config->get('callhome_enabled');
    if (!$enabled) {
      return FALSE;
    }

    // Get full page url, with domain name, that caused the exception.
    $currentRequest = \Drupal::request();
    $fullUrl = $currentRequest->getSchemeAndHttpHost() . $currentRequest->getRequestUri();

    // Assume the status code is 500 by default.
    $statusCode = 500;

    if ($exception instanceof HttpExceptionInterface) {
      $statusCode = $exception->getStatusCode();
    }

    if($statusCode >= 400 && $statusCode <= 499 && !$config->get('include_400_errors')) {
      return FALSE;
    }

    $data = [
      'data' => [
        'type' => 'node--error_message',
        'attributes' => [
          'title' => $siteName . ': ' . $error['@message'],
          'field_error_message' => [
            'value' => $error['@message'],
          ],
          'field_error_backtrace' => [
            'value' => $error['@backtrace_string'],
          ],
          'field_error_url' => [
            'uri' => $fullUrl
          ],
          'field_error_status_code' => [
            'value' => $statusCode,
          ],
          'field_error_date' => [
            'value' => time(),
          ],
          'field_error_level' => [
            'value' => $error['severity_level'],
          ]
        ],
      ]
    ];

    if($error['%file']) {
      $data['data']['attributes']['field_error_file_name'] = [
        'value' => $error['%file'],
      ];
    }

    if($error['%function']) {
      $data['data']['attributes']['field_error_function'] = [
        'value' => $error['%function'],
      ];
    }

    if($error['%line']) {
      $data['data']['attributes']['field_error_line_number'] = [
        'value' => $error['%line'],
      ];
    }

    // Attach a reference to the website id if it's set.
    $websiteUuid = $config->get('website_uuid');
    if(!empty($websiteUuid)) {
      // The api site has a field called field_website that has a reference to the website entity.
      $data['data']['relationships']['field_error_website'] = [
        'data' => [
          'type' => 'node--website',
          'id' => $websiteUuid,
        ]
      ];
    }

    $client = \Drupal::httpClient();
    $apiBase = $config->get('apiurl');
    $apiKey = $config->get('apikey');
    $headers = [
      'api-key' => $apiKey,
      'Accept' => 'application/vnd.api+json',
      'Content-Type' => 'application/vnd.api+json',
    ];
    $data = [
      'body' => json_encode($data),
      'headers' => $headers,
    ];

    try {
      $client->post($apiBase . '/node/error_message', $data);
    } catch (\Exception $e) {
      \Drupal::logger('rootid_callhome')->error('Failed to report exception: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

    // By returning false we're telling Drupal to continue with its normal exception handling.
    return FALSE;
  }


}