<?php
declare(strict_types=1);

/*
 * This file is part of the Stinger Doctrine Entity Search package.
 *
 * (c) Oliver Kotte <oliver.kotte@stinger-soft.net>
 * (c) Florian Meyer <florian.meyer@stinger-soft.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace StingerSoft\DoctrineEntitySearchBundle\Tests\Integration;

use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\NullLogger;
use StingerSoft\EntitySearchBundle\Model\Message\SaveDocumentMessage;
use StingerSoft\DoctrineEntitySearchBundle\StingerSoftDoctrineEntitySearchBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Application with nothing but the bundle and what it requires
 */
class TestKernel extends Kernel {

	use MicroKernelTrait;

	public function __construct(private readonly bool $async = false) {
		parent::__construct($async ? 'async' : 'sync', true);
	}

	public function registerBundles(): iterable {
		yield new FrameworkBundle();
		yield new TwigBundle();
		yield new DoctrineBundle();
		foreach(StingerSoftDoctrineEntitySearchBundle::getRequiredBundles('test') as $bundle) {
			yield new $bundle();
		}
	}

	protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void {
		$container->loadFromExtension('framework', array(
			'test'                  => true,
			'secret'                => 'test',
			'http_method_override'  => false,
			'handle_all_throwables' => true,
			'php_errors'            => array('log' => true),
			'default_locale'        => 'en',
			'translator'            => array('fallbacks' => array('en')),
			'session'               => array('storage_factory_id' => 'session.storage.factory.mock_file', 'handler_id' => null, 'cookie_secure' => 'auto', 'cookie_samesite' => 'lax'),
			'form'                  => array('enabled' => true, 'csrf_protection' => false),
			'router'                => array('utf8' => true),
			'validation'            => array('email_validation_mode' => 'html5'),
			'messenger'             => $this->async ? array(
				'transports' => array('memory' => 'in-memory://'),
				'routing'    => array(SaveDocumentMessage::class => 'memory')
			) : array('enabled' => true)
		));
		// Would write to stderr otherwise
		$container->register('logger', NullLogger::class);
		$container->loadFromExtension('twig', array('strict_variables' => true));
		$orm = array(
			'auto_mapping' => true,
			'mappings'     => array('Fixtures' => array(
				'type'   => 'attribute',
				'dir'    => dirname(__DIR__) . '/Fixtures/ORM',
				'prefix' => 'StingerSoft\DoctrineEntitySearchBundle\Tests\Fixtures\ORM'
			))
		);
		// Options which exist in DoctrineBundle 2 only, their defaults are deprecated
		if(version_compare(InstalledVersions::getVersion('doctrine/doctrine-bundle'), '3', '<')) {
			$orm += array('auto_generate_proxy_classes' => true, 'enable_lazy_ghost_objects' => true, 'controller_resolver' => array('auto_mapping' => false));
			if(PHP_VERSION_ID >= 80400) {
				$orm['enable_native_lazy_objects'] = true;
			}
		}
		$container->loadFromExtension('doctrine', array(
			'dbal' => array('driver' => 'pdo_sqlite', 'memory' => true),
			'orm'  => $orm
		));
		$container->loadFromExtension('stinger_soft_entity_search', array(
			'enable_indexing' => true,
			'enable_async'    => $this->async,
			'search_service'  => 'stinger_soft.doctrine_entity_search.search_service'
		));
	}

	protected function configureRoutes(RoutingConfigurator $routes): void {
		$routes->import('@StingerSoftEntitySearchBundle/Resources/config/routing.yml');
	}

	public function getProjectDir(): string {
		return sys_get_temp_dir() . '/stinger-doctrine-entity-search-bundle/' . self::VERSION;
	}
}
