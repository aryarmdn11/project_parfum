<?php

require_once __DIR__ . '/config.php';

header('Content-Type: text/plain');

echo 'PHP VERSION: ' . PHP_VERSION . PHP_EOL;
echo 'PRODUCTION: ' . (MIDTRANS_IS_PRODUCTION ? 'TRUE' : 'FALSE') . PHP_EOL;
echo 'SERVER KEY: ' . (MIDTRANS_SERVER_KEY !== '' ? 'TERISI' : 'KOSONG') . PHP_EOL;
echo 'CLIENT KEY: ' . (MIDTRANS_CLIENT_KEY !== '' ? 'TERISI' : 'KOSONG') . PHP_EOL;
echo 'SIGNATURE KEY: ' . (MIDTRANS_SIGNATURE_KEY !== '' ? 'TERISI' : 'KOSONG') . PHP_EOL;