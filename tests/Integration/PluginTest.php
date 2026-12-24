<?php declare(strict_types=1);
namespace Nevay\SPI\Integration;

use Composer\InstalledVersions;
use Composer\Util\Filesystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use stdClass;
use function dirname;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function json_decode;
use function json_encode;
use function mkdir;
use function proc_close;
use function proc_open;
use function stream_get_contents;
use function sys_get_temp_dir;
use function uniqid;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const PHP_BINARY;

#[CoversNothing]
final class PluginTest extends TestCase {

    private const SERVICE = 'Acme\\Service\\Service';

    private string $project;

    protected function setUp(): void {
        $this->project = sys_get_temp_dir() . '/spi-integration-' . uniqid();
        mkdir($this->project . '/home', recursive: true);
    }

    protected function tearDown(): void {
        (new Filesystem())->removeDirectory($this->project);
    }

    public function testLoadsProvidersFromExtraSpi(): void {
        $this->install(['acme/provider-a' => '^1.0']);

        $this->assertSame(['Acme\\ProviderA\\ProviderA'], $this->loadProviders(self::SERVICE));
    }

    public function testMergesServiceNamesWithAndWithoutLeadingBackslash(): void {
        $this->install(['acme/provider-a' => '^1.0', 'acme/provider-b' => '^1.0']);

        $this->assertEqualsCanonicalizing(['Acme\\ProviderA\\ProviderA', 'Acme\\ProviderB\\ProviderB'], $this->loadProviders(self::SERVICE));
    }

    public function testSkipsProvidersOfDevPackagesOnNoDevDump(): void {
        $this->install(['acme/provider-a' => '^1.0'], ['acme/provider-b' => '^1.0']);
        $this->assertEqualsCanonicalizing(['Acme\\ProviderA\\ProviderA', 'Acme\\ProviderB\\ProviderB'], $this->loadProviders(self::SERVICE));

        $this->composer('dump-autoload', '--no-dev');
        $this->assertSame(['Acme\\ProviderA\\ProviderA'], $this->loadProviders(self::SERVICE));

        $this->composer('dump-autoload');
        $this->assertEqualsCanonicalizing(['Acme\\ProviderA\\ProviderA', 'Acme\\ProviderB\\ProviderB'], $this->loadProviders(self::SERVICE));
    }

    public function testCollectsProvidersFromAutoloadFilesAndPrunesThem(): void {
        $this->install(['acme/provider-files' => '^1.0']);

        $this->assertSame(['Acme\\ProviderFiles\\ProviderFiles'], $this->loadProviders(self::SERVICE));
        $autoloadFiles = $this->project . '/vendor/composer/autoload_files.php';
        $this->assertStringNotContainsString('register.php', file_exists($autoloadFiles) ? (string) file_get_contents($autoloadFiles) : '');
    }

    public function testSkipsProvidersWithUnmetPackageDependency(): void {
        $this->install(['acme/provider-a' => '^1.0', 'acme/provider-unmet' => '^1.0']);

        $this->assertSame(['Acme\\ProviderA\\ProviderA'], $this->loadProviders(self::SERVICE));
    }

    public function testLoadsServiceClassAsItsOwnProvider(): void {
        $this->install(['acme/concrete' => '^1.0']);

        $this->assertSame(['Acme\\Concrete\\Concrete'], $this->loadProviders('Acme\\Concrete\\Concrete'));
    }

    /**
     * @param array<string, string> $require
     * @param array<string, string> $requireDev
     */
    private function install(array $require, array $requireDev = []): void {
        $root = dirname(__DIR__, 2);
        $composerJson = [
            'name' => 'acme/project',
            'require' => ['tbachert/spi' => '*'] + $require,
            'require-dev' => $requireDev ?: new stdClass(),
            'repositories' => [
                ['type' => 'path', 'url' => __DIR__ . '/Fixtures/packages/*'],
                ['type' => 'path', 'url' => $root],
                ['type' => 'package', 'package' => [
                    'name' => 'composer/semver',
                    'version' => InstalledVersions::getPrettyVersion('composer/semver'),
                    'dist' => ['type' => 'path', 'url' => $root . '/vendor/composer/semver'],
                    'autoload' => ['psr-4' => ['Composer\\Semver\\' => 'src/']],
                ]],
                ['packagist.org' => false],
            ],
            'minimum-stability' => 'dev',
            'config' => ['allow-plugins' => ['tbachert/spi' => true]],
        ];
        file_put_contents($this->project . '/composer.json', json_encode($composerJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $this->composer('install');
    }

    private function composer(string ...$args): void {
        $composer = getenv('COMPOSER_BINARY') ?: dirname(__DIR__, 2) . '/vendor/bin/composer';
        [$exitCode, $output] = $this->execute([PHP_BINARY, $composer, ...$args, '--no-interaction', '--working-dir=' . $this->project], [
            'COMPOSER_HOME' => $this->project . '/home',
            'COMPOSER_CACHE_DIR' => $this->project . '/home/cache',
            'COMPOSER_NO_AUDIT' => '1',
        ]);

        $this->assertSame(0, $exitCode, $output);
    }

    /**
     * @return list<string>
     */
    private function loadProviders(string $service): array {
        [$exitCode, $output] = $this->execute([PHP_BINARY, __DIR__ . '/Fixtures/load-providers.php', $this->project, $service]);
        $this->assertSame(0, $exitCode, $output);

        return json_decode($output, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $env
     * @return array{int, string}
     */
    private function execute(array $command, array $env = []): array {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env + getenv());
        $output = stream_get_contents($pipes[1]);
        $exitCode = proc_close($process);

        return [$exitCode, (string) $output];
    }
}
