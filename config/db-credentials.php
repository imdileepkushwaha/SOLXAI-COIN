<?php
/**
 * DB credentials — managed by Super Admin → Settings → Online & Offline DB.
 * Do not commit real production secrets to public repos.
 */
return array (
  'mode' => 'auto',
  'online' => 
  array (
    'host' => 'localhost',
    'port' => '3306',
    'name' => 'solxaicoin_db',
    'user' => 'solxaicoin_db',
    'pass' => '%91q#UhipdMYq7zq',
  ),
  'offline' => 
  array (
    'host' => 'localhost',
    'port' => '3306',
    'name' => 'solxaicoin_db',
    'user' => 'root',
    'pass' => '',
  ),
);
