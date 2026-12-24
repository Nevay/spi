<?php declare(strict_types=1);

use Nevay\SPI\ServiceLoader;

require $argv[1] . '/vendor/autoload.php';

echo json_encode(array_keys(iterator_to_array(ServiceLoader::load($argv[2]))), JSON_THROW_ON_ERROR);
