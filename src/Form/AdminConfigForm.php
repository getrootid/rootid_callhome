<?php

namespace Drupal\rootid_callhome\Form;


use Drupal\Core\Form\ConfigFormBase;

class AdminConfigForm extends ConfigFormBase
{

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return [
      'rootid_callhome.settings',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'rootid_callhome_admin_config_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, \Drupal\Core\Form\FormStateInterface $form_state) {
    $config = $this->config('rootid_callhome.settings');

    $form['callhome_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Call Home'),
      '#default_value' => $config->get('callhome_enabled'),
      '#description' => $this->t('Enable or disable the call home functionality.'),
    ];

    $form['apiurl'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Call Home API URL'),
      '#default_value' => $config->get('apiurl'),
      '#description' => $this->t('The endpoint URL to which exceptions will be reported.'),
    ];

    $form['apikey'] = [
      '#type' => 'textfield',
      '#title' => $this->t('API Key'),
      '#default_value' => $config->get('apikey'),
      '#description' => $this->t('The API key used for authenticating with the call home endpoint.'),
    ];

    $form['website_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Website ID'),
      '#description' => $this->t('An id set on the API site that uniquely identifies this website.'),
      '#default_value' => $config->get('website_id')
    ];

    $form['include_400_errors'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Include 400 Level Errors'),
      '#default_value' => $config->get('include_400_errors'),
      '#description' => $this->t('Include client-side (400 level) errors in the reports sent to the call home endpoint.'),
    ];

    $form['max_error_level'] = [
      '#type' => 'select',
      '#title' => $this->t('Max Reporting Level'),
      '#options' => [
        7 => $this->t('Debug'),
        6 => $this->t('Info'),
        5 => $this->t('Notice'),
        4 => $this->t('Warning'),
        3 => $this->t('Error'),
        2 => $this->t('Critical'),
        1 => $this->t('Alert'),
        0 => $this->t('Emergency'),
      ],
      '#default_value' => $config->get('max_error_level') ?: 3,
      '#description' => $this->t('The maximum error level to report to the call home endpoint.'),
    ];



    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, \Drupal\Core\Form\FormStateInterface $form_state) {
    $websiteUuid = null;

    // if the apikey and appiurl are set, and the website_id is set,
    // fetch the uuid of the website node using the field_website_id value.
    if(!empty($form_state->getValue('apiurl')) &&
       !empty($form_state->getValue('apikey')) &&
       !empty($form_state->getValue('website_id'))) {

      $client = \Drupal::httpClient();
      $apiBase = rtrim($form_state->getValue('apiurl'), '/');
      $apiKey = $form_state->getValue('apikey');
      $websiteId = $form_state->getValue('website_id');
      $headers = [
        'api-key' => $apiKey,
        'Accept' => 'application/vnd.api+json',
      ];

      try {
        $response = $client->get($apiBase . '/node/website?filter[field_website_id]=' . $websiteId, [
          'headers' => $headers,
        ]);

        $data = json_decode($response->getBody(), TRUE);
        if(!empty($data['data'][0]['id'])) {
          // Save the uuid of the website node in the config.
          $websiteUuid = $data['data'][0]['id'];
        }
      }
      catch (\Exception $e) {
        \Drupal::messenger()->addError($this->t('Failed to validate Website ID with the Call Home API: @message', ['@message' => $e->getMessage()]));
      }
    }



    $this->config('rootid_callhome.settings')
      ->set('callhome_enabled', $form_state->getValue('callhome_enabled'))
      ->set('apiurl', $form_state->getValue('apiurl'))
      ->set('apikey', $form_state->getValue('apikey'))
      ->set('website_id', $form_state->getValue('website_id'))
      ->set('website_uuid', $websiteUuid)
      ->set('max_error_level', $form_state->getValue('max_error_level'))
      ->set('include_400_errors', $form_state->getValue('include_400_errors'))
      ->save();
    parent::submitForm($form, $form_state);
  }
}