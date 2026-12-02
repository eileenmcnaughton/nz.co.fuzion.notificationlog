<?php

function _civicrm_api3_notification_log_retryfromcsv_spec(&$params) {
  $params['csv']['api.required'] = TRUE;
  $params['csv']['description'] = 'Name of a CSV file in the CiviCRM upload directory';
  $params['payment_processor']['api.required'] = TRUE;
  // @Todo: Additional params for parsing CSV
}

function civicrm_api3_notification_log_retryfromcsv($params) {
  $csv_file = file(_civicrm_api3_notification_log_retryfromcsv_resolve_path($params['csv']));
  if ($csv_file === FALSE) {
    throw new CRM_Core_Exception('an error occurred reading from CSV file');
  }

  $logs = array_map('str_getcsv', $csv_file);

  foreach ($logs as $i => $log) {
    // Skip CSV headers
    if ($i == 0) {
      $headers = $log;
      continue;
    }
    $response = [];
    foreach ($log as $j => $entry) {
      $response[$headers[$j]] = $entry;
    }

    if (!CRM_Utils_Rule::positiveInteger($response['x_invoice_num'] ?? NULL)) {
      print "Skipping row $i: invalid invoice number\n";
      continue;
    }

    // Get subscription_id
    $subscription_id = CRM_Core_DAO::singleValueQuery('SELECT processor_id FROM civicrm_contribution_recur r
                                    LEFT JOIN civicrm_contribution c
                                    ON c.contribution_recur_id = r.id
                                    WHERE c.id = %1', [1 => [$response['x_invoice_num'], 'Positive']]);
    if (empty($subscription_id)) {
      print "Failed to find subscription id for invoice {$response['x_invoice_num']} \n";
      continue;
    }
    $submit_date = DateTime::createFromFormat('d-M-Y h:i:s A e', $response['x_submit_date']);

    if ($params['payment_processor'] == 'AuthNet') {
      $anet = new CRM_Core_Payment_AuthorizeNetIPN(
        array_merge($response, ['x_subscription_id' => $subscription_id, 'receive_date' => $submit_date->format('Y-m-d H:i:s')])
      );
      try {
        $anet->main();
      }
      catch (Exception $e) {
        // pass
      }
    }
  }
}

/**
 * Resolve the csv parameter to a file inside the CiviCRM upload directory.
 *
 * @param string $csv
 *   File name (relative to the upload directory) or absolute path.
 *
 * @return string
 *   The real path of the file.
 *
 * @throws \CRM_Core_Exception
 *   If the file does not exist or lies outside the upload directory.
 */
function _civicrm_api3_notification_log_retryfromcsv_resolve_path($csv) {
  $uploadDir = realpath(CRM_Core_Config::singleton()->uploadDir);
  if (!$uploadDir) {
    throw new CRM_Core_Exception('CiviCRM upload directory is not configured');
  }
  $candidate = CRM_Utils_File::isAbsolute($csv) ? $csv : $uploadDir . DIRECTORY_SEPARATOR . $csv;
  $path = realpath($candidate);
  if ($path === FALSE || !is_file($path) || !CRM_Utils_File::isChildPath($uploadDir, $path)) {
    throw new CRM_Core_Exception('CSV file must be an existing file within the CiviCRM upload directory');
  }
  return $path;
}
