<?php declare(strict_types=1);

use Acme\ProviderFiles\ProviderFiles;
use Acme\Service\Service;
use Nevay\SPI\ServiceLoader;

ServiceLoader::register(Service::class, ProviderFiles::class);
