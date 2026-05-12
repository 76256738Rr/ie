<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\RouteCollectionBuilder;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    private const CONFIG_EXTS = '.{php,xml,yaml,yml}';

    public function registerBundles(): iterable
    {
        $contents = require $this->getProjectDir().'/config/bundles.php';
        foreach ($contents as $class => $envs) {
            if ($envs[$this->environment] ?? $envs['all'] ?? false) {
                yield new $class();
            }
        }
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__);
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->addResource(new FileResource($this->getProjectDir().'/config/bundles.php'));
        $container->setParameter('container.dumper.inline_class_loader', \PHP_VERSION_ID < 70400 || $this->debug);
        $container->setParameter('container.dumper.inline_factories', true);
        $confDir = $this->getProjectDir().'/config';

        $loader->load($confDir.'/{packages}/*'.self::CONFIG_EXTS, 'glob');
        $this->loadEnvSpecificPackages($confDir, $loader);
        $loader->load($confDir.'/{services}'.self::CONFIG_EXTS, 'glob');
        $loader->load($confDir.'/{services}_'.$this->environment.self::CONFIG_EXTS, 'glob');
    }

    protected function configureRoutes(RouteCollectionBuilder $routes): void
    {
        $confDir = $this->getProjectDir().'/config';

        $envRoutesDir = $confDir.'/routes/'.$this->environment;
        if (is_dir($envRoutesDir)) {
            $routeFiles = array_merge(
                glob($envRoutesDir.'/*.yaml') ?: [],
                glob($envRoutesDir.'/*.yml') ?: []
            );
            $skipProfilerRoutes = !class_exists(\Symfony\Bundle\WebProfilerBundle\WebProfilerBundle::class);
            foreach ($routeFiles as $file) {
                $base = basename($file);
                if ($skipProfilerRoutes && 0 === strcasecmp($base, 'web_profiler.yaml')) {
                    continue;
                }
                if ($skipProfilerRoutes && 0 === strcasecmp($base, 'web_profiler.yml')) {
                    continue;
                }
                $routes->import($file, '/', null);
            }
        } else {
            $routes->import($confDir.'/{routes}/'.$this->environment.'/*'.self::CONFIG_EXTS, '/', 'glob');
        }

        $routes->import($confDir.'/{routes}/*'.self::CONFIG_EXTS, '/', 'glob');
        $routes->import($confDir.'/{routes}'.self::CONFIG_EXTS, '/', 'glob');
    }

    /**
     * Omite web_profiler.yaml / debug.yaml si los bundles no están en vendor (p. ej. composer install --no-dev).
     */
    private function loadEnvSpecificPackages(string $confDir, LoaderInterface $loader): void
    {
        $envDir = $confDir.'/packages/'.$this->environment;
        if (!is_dir($envDir)) {
            $loader->load($confDir.'/{packages}/'.$this->environment.'/*'.self::CONFIG_EXTS, 'glob');

            return;
        }

        $files = array_merge(
            glob($envDir.'/*.yaml') ?: [],
            glob($envDir.'/*.yml') ?: [],
            glob($envDir.'/*.xml') ?: [],
            glob($envDir.'/*.php') ?: []
        );
        $skipProfilerCfg = !class_exists(\Symfony\Bundle\WebProfilerBundle\WebProfilerBundle::class);
        $skipDebugCfg = !class_exists(\Symfony\Bundle\DebugBundle\DebugBundle::class);

        foreach ($files as $file) {
            $base = basename($file);
            if ($skipProfilerCfg && (0 === strcasecmp($base, 'web_profiler.yaml') || 0 === strcasecmp($base, 'web_profiler.yml'))) {
                continue;
            }
            if ($skipDebugCfg && (0 === strcasecmp($base, 'debug.yaml') || 0 === strcasecmp($base, 'debug.yml'))) {
                continue;
            }
            $loader->load($file);
        }
    }
}
