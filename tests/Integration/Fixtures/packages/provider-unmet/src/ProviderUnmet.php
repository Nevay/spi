<?php declare(strict_types=1);
namespace Acme\ProviderUnmet;

use Acme\Service\Service;
use Nevay\SPI\ServiceProviderDependency\PackageDependency;

#[PackageDependency('acme/missing', '^1.0')]
final class ProviderUnmet implements Service {

}
